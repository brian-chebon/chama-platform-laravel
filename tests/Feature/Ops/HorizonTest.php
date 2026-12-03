<?php

declare(strict_types=1);

use App\Domain\Identity\Jobs\IssueOtp;
use App\Domain\Identity\Notifications\ConfirmEmailAddress;
use App\Domain\Messaging\Jobs\SendSms;
use App\Domain\Shared\QueueName;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Attributes\Queue as QueueAttribute;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

// Redis queues worked by Horizon (SPEC §23), and its dashboard at /horizon for super-admins with 2FA (SPEC §17).

describe('the dashboard', function (): void {
    it('sends a guest to sign in', function (): void {
        $this->get('/horizon')->assertRedirect(route('login'));
    });

    it('is closed to everyone but a super-admin with 2FA', function (User $user, int $status): void {
        $this->actingAs($user)->get('/horizon')->assertStatus($status);
    })->with([
        'a member' => [fn (): User => User::factory()->withTwoFactor()->create(), 403],
        'a super-admin without 2FA' => [fn (): User => User::factory()->create(['is_super_admin' => true]), 403],
        'a super-admin with 2FA' => [fn (): User => User::factory()->withTwoFactor()->create(['is_super_admin' => true]), 200],
    ]);

    it('stays closed when the app runs as local, unlike Horizon\'s stock check', function (): void {
        $this->app->detectEnvironment(fn (): string => 'local');

        $this->actingAs(User::factory()->withTwoFactor()->create())->get('/horizon')->assertForbidden();
    });
});

describe('the queues', function (): void {
    /**
     * The supervisors one environment runs, with the defaults merged in, as Horizon does.
     *
     * @return array<string, array<string, mixed>>
     */
    function supervisorsFor(string $environment): array
    {
        $defaults = config('horizon.defaults');
        $supervisors = [];

        foreach (config("horizon.environments.{$environment}") as $name => $overrides) {
            $supervisors[$name] = array_merge($defaults[$name] ?? [], $overrides);
        }

        return $supervisors;
    }

    it('gives every queue exactly one supervisor', function (string $environment): void {
        $worked = [];

        foreach (supervisorsFor($environment) as $supervisor) {
            array_push($worked, ...$supervisor['queue']);
        }

        sort($worked);
        $queues = array_map(fn (QueueName $queue): string => $queue->value, QueueName::cases());
        sort($queues);

        expect($worked)->toBe($queues);
    })->with(['production', 'local']);

    it('lets every job finish before its connection would hand it to another worker', function (string $environment): void {
        foreach (supervisorsFor($environment) as $name => $supervisor) {
            $connection = config("queue.connections.{$supervisor['connection']}");

            expect($connection['driver'])->toBe('redis')
                ->and($supervisor['timeout'] + 30)->toBeLessThanOrEqual($connection['retry_after'], "Supervisor {$name}: timeout too close to retry_after.")
                ->and($connection['after_commit'])->toBeTrue();
        }
    })->with(['production', 'local']);

    it('makes every queued job and notification name its queue', function (): void {
        $queued = [];

        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            $class = 'App\\'.Str::of($file->getRelativePathname())->replace(['/', '.php'], ['\\', ''])->toString();

            if (! class_exists($class) || ! is_subclass_of($class, ShouldQueue::class)) {
                continue;
            }

            $attributes = new ReflectionClass($class)->getAttributes(QueueAttribute::class);
            expect($attributes)->toHaveCount(1, "{$class} needs #[Queue(QueueName::...)].")
                ->and(QueueName::tryFrom($attributes[0]->newInstance()->queue))->not->toBeNull("{$class} names an unknown queue.");
            $queued[] = $class;
        }

        expect($queued)->toContain(IssueOtp::class, SendSms::class, ConfirmEmailAddress::class);
    });

    it('puts texts and emails on the notifications queue', function (): void {
        Queue::fake();

        dispatch(new IssueOtp('+254700000010'));
        dispatch(new SendSms('+254700000010', 'Hello'));
        Notification::route('mail', 'amani@example.com')->notify(new ConfirmEmailAddress('Amani', 'https://example.com', 60));

        Queue::assertPushedOn('notifications', IssueOtp::class);
        Queue::assertPushedOn('notifications', SendSms::class);
        Queue::assertPushedOn('notifications', SendQueuedNotifications::class);
    });
});
