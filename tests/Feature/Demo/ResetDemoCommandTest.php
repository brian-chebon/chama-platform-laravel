<?php

declare(strict_types=1);

use App\Domain\Groups\Models\Group;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('refuses to run outside demo mode', function (): void {
    config()->set('demo.enabled', false);

    $this->artisan('demo:reset', ['--force' => true])
        ->expectsOutputToContain('Demo mode is off')
        ->assertFailed();

    expect(Group::query()->count())->toBe(0);
});

/**
 * Stands in for migrate:fresh, which would drop the tables under the test's transaction. It extends the real command, so
 * it shares the production ban (DB::prohibitDestructiveCommands) and refuses exactly when the real one would.
 */
function fakeMigrateFresh(int $result = Command::SUCCESS): FreshCommand
{
    $fresh = new class(resolve('migrator')) extends FreshCommand
    {
        public int $runs = 0;

        public int $result = self::SUCCESS;

        public function handle(): int
        {
            if ($this->isProhibited()) {
                return self::FAILURE;
            }

            $this->runs++;

            return $this->result;
        }
    };
    $fresh->result = $result;
    Artisan::registerCommand($fresh);

    return $fresh;
}

describe('in demo mode', function (): void {
    beforeEach(function (): void {
        config()->set(['demo.enabled' => true, 'demo.history_months' => 1]);
        Storage::fake('local');
    });

    afterEach(function (): void {
        FreshCommand::prohibit(false);
    });

    it('rebuilds the database, then seeds the demo', function (): void {
        $fresh = fakeMigrateFresh();

        $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

        expect($fresh->runs)->toBe(1)
            ->and(Group::query()->count())->toBe(4);
    });

    it("deletes the wiped groups' documents; the sandbox's are uploaded again", function (): void {
        fakeMigrateFresh();
        Storage::disk('local')->put('groups/01OLDGROUP/documents/old.pdf', 'yesterday');
        Storage::disk('local')->put('statements/keep.txt', 'not a group document');

        $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

        Storage::disk('local')->assertMissing('groups/01OLDGROUP/documents/old.pdf');
        Storage::disk('local')->assertExists('statements/keep.txt');
        expect(Storage::disk('local')->allFiles('groups'))->toHaveCount(3);
    });

    it('still runs where destructive commands are banned, as on the production demo server', function (): void {
        DB::prohibitDestructiveCommands();
        $fresh = fakeMigrateFresh();

        $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

        expect($fresh->runs)->toBe(1);
    });

    it('seeds nothing when the wipe fails', function (): void {
        fakeMigrateFresh(Command::FAILURE);

        $this->artisan('demo:reset', ['--force' => true])
            ->expectsOutputToContain('the demo data was not seeded')
            ->assertFailed();

        expect(Group::query()->count())->toBe(0);
    });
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
