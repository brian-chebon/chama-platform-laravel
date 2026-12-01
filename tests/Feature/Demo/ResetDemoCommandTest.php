<?php

declare(strict_types=1);

use App\Domain\Groups\Models\Group;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

it('refuses to run outside demo mode', function (): void {
    config()->set('demo.enabled', false);

    $this->artisan('demo:reset', ['--force' => true])
        ->expectsOutputToContain('Demo mode is off')
        ->assertFailed();

    expect(Group::query()->count())->toBe(0);
});

it('rebuilds the database, then seeds the demo', function (): void {
    config()->set(['demo.enabled' => true, 'demo.history_months' => 1]);

    // The real migrate:fresh would drop the tables under this test's transaction, so it is swapped for a stand-in that
    // only counts its runs.
    $fresh = new #[Signature('migrate:fresh {--force}')] class extends Command
    {
        public int $runs = 0;

        public function handle(): int
        {
            $this->runs++;

            return self::SUCCESS;
        }
    };
    Artisan::registerCommand($fresh);

    $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

    expect($fresh->runs)->toBe(1)
        ->and(Group::query()->count())->toBe(4);
});

it('runs every night at 03:00 EAT, only in demo mode', function (): void {
    $event = collect(resolve(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'demo:reset'));

    expect($event)->toBeInstanceOf(Event::class)
        ->and($event->expression)->toBe('0 3 * * *')
        ->and($event->timezone)->toBe('Africa/Nairobi')
        ->and($event->command)->toContain('--force');

    config()->set('demo.enabled', false);
    expect($event->filtersPass(app()))->toBeFalse();

    config()->set('demo.enabled', true);
    expect($event->filtersPass(app()))->toBeTrue();
});
