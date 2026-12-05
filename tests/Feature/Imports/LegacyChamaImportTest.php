<?php

declare(strict_types=1);

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Ledger\Models\JournalEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Tests\Concerns\InteractsWithGroups;

// The 2022 Women-group-chama importer (SPEC §19, ADR 0012), against a copy of the old app's tables and rows.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    config(['database.connections.legacy_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    $legacy = Schema::connection('legacy_test');
    $legacy->create('doctorapp', function (Blueprint $t): void {
        $t->string('fname');
        $t->string('lname');
        $t->string('email');
        $t->string('contact')->primary();
        $t->string('docapp');
    });
    $legacy->create('payment', function (Blueprint $t): void {
        $t->integer('Payment_id')->primary();
        $t->integer('Amount');
        $t->string('customer_id');
        $t->string('payment_type');
    });
    $legacy->create('package', function (Blueprint $t): void {
        $t->string('Package_id')->primary();
        $t->string('Package_name');
        $t->integer('Amount');
    });
    $legacy->create('trainer', function (Blueprint $t): void {
        $t->integer('Trainer_id')->primary();
        $t->string('Name');
        $t->integer('phone');
    });
    // The rows in the old app's loginsystem.sql.
    DB::connection('legacy_test')->table('doctorapp')->insert([
        ['fname' => '', 'lname' => '', 'email' => '', 'contact' => '101', 'docapp' => '101'],
        ['fname' => 'Raj', 'lname' => 'kumar', 'email' => 'kumar@gmail.com', 'contact' => '201', 'docapp' => '101'],
        ['fname' => 'saurabh', 'lname' => 'kumar', 'email' => 'kumar121@gmail.com', 'contact' => '202', 'docapp' => '102'],
        ['fname' => 'surya', 'lname' => 'raj', 'email' => 'raj1242gmail.com', 'contact' => '203', 'docapp' => '101'],
        ['fname' => 'Raman', 'lname' => 'kumar', 'email' => 'raman@gmail.com', 'contact' => '204', 'docapp' => '103'],
    ]);
    DB::connection('legacy_test')->table('payment')->insert([
        ['Payment_id' => 301, 'Amount' => 1500, 'customer_id' => '201', 'payment_type' => 'cash'],
        ['Payment_id' => 302, 'Amount' => 800, 'customer_id' => '202', 'payment_type' => 'card'],
        ['Payment_id' => 303, 'Amount' => 1000, 'customer_id' => '203', 'payment_type' => 'cheque'],
        ['Payment_id' => 304, 'Amount' => 1500, 'customer_id' => '204', 'payment_type' => 'cash'],
        ['Payment_id' => 305, 'Amount' => 700, 'customer_id' => '999', 'payment_type' => 'cash'],
    ]);
    DB::connection('legacy_test')->table('package')->insert([
        ['Package_id' => '121', 'Package_name' => 'House loan', 'Amount' => 60000],
        ['Package_id' => '128', 'Package_name' => 'Mkulima loan', 'Amount' => 30000],
    ]);
    DB::connection('legacy_test')->table('trainer')->insert([
        ['Trainer_id' => 234, 'Name' => 'Judy Lam', 'phone' => 2147483647],
    ]);
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group', 'slug' => 'umoja']);
});

function legacyImport(array $options = []): PendingCommand
{
    return test()->artisan('import:legacy-chama', ['connection' => 'legacy_test', 'group' => 'umoja', '--as-of' => '2026-01-01', ...$options]);
}

it('brings in the members and their payments as opening savings, and says what it left out', function (): void {
    legacyImport()
        ->expectsOutputToContain('Into Umoja Women Group, as of 2026-01-01')
        ->expectsOutputToContain('New savings brought in: KES 4,800.00')
        ->expectsOutputToContain('Skipped member 101: no name or member number')
        ->expectsOutputToContain('Skipped payment 305: no member 999')
        ->expectsOutputToContain('"raj1242gmail.com" is not an email address')
        ->expectsOutputToContain('House loan (up to KES 60,000), Mkulima loan (up to KES 30,000)')
        ->expectsOutputToContain('1 mentor(s) not imported')
        ->assertSuccessful();

    resolve(CurrentGroup::class)->run($this->group, function (): void {
        $raj = Membership::query()->where('member_no', 'L-201')->sole();
        $ledger = resolve(LedgerService::class);

        expect(Membership::query()->pluck('member_no')->sort()->values()->all())->toBe(['L-201', 'L-202', 'L-203', 'L-204'])
            ->and($raj->user->name)->toBe('Raj kumar')
            ->and($raj->user->email)->toBe('kumar@gmail.com')
            ->and($raj->joined_at->toDateString())->toBe('2026-01-01')
            ->and(Membership::query()->where('member_no', 'L-203')->sole()->user->email)->toBeNull()
            ->and($ledger->balance(AccountCode::MemberSavings, $raj)->minor)->toBe(150_000)
            ->and($ledger->balance(AccountCode::CashWithTreasurer)->minor)->toBe(480_000)
            ->and(JournalEntry::query()->pluck('effective_date')->map->toDateString()->unique()->all())->toBe(['2026-01-01'])
            ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
    });
});

it('adds nothing twice when run again', function (): void {
    legacyImport()->assertSuccessful();
    legacyImport()->expectsOutputToContain('New savings brought in: KES 0.00')->assertSuccessful();

    resolve(CurrentGroup::class)->run($this->group, function (): void {
        expect(Membership::query()->count())->toBe(4)
            ->and(JournalEntry::query()->count())->toBe(4);
    });
    expect(User::query()->count())->toBe(4);
});

it('saves nothing on a dry run', function (): void {
    legacyImport(['--dry-run' => true])
        ->expectsOutputToContain('Dry run: nothing was saved.')
        ->expectsOutputToContain('New savings brought in: KES 4,800.00')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(0);
    expect(resolve(CurrentGroup::class)->run($this->group, fn (): int => JournalEntry::query()->count()))->toBe(0);
});

it('refuses a group that does not exist', function (): void {
    test()->artisan('import:legacy-chama', ['connection' => 'legacy_test', 'group' => 'nope'])
        ->expectsOutputToContain('No group nope.')
        ->assertFailed();
});
