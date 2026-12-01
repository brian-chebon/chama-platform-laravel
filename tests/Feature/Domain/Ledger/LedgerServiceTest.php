<?php

use App\Domain\Groups\Exceptions\MissingCurrentGroup;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\Exceptions\ImmutableLedgerRecord;
use App\Domain\Ledger\Exceptions\InvalidPosting;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Shared\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithGroups;

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->group = $this->actingInGroup($this->createGroupWithChart());
    $this->member = $this->createMember();
    $this->ledger = resolve(LedgerService::class);
});

it('posts a balanced entry and updates the balances', function (): void {
    $entry = $this->ledger->post($this->cashContribution($this->member, 50_000));

    expect($entry->lines)->toHaveCount(2)
        ->and($entry->totalDebitMinor())->toBe(50_000)
        ->and($entry->effective_date->toDateString())->toBe(now('Africa/Nairobi')->toDateString())
        ->and($this->ledger->balance(AccountCode::CashWithTreasurer)->minor)->toBe(50_000)
        ->and($this->ledger->balance(AccountCode::MemberSavings, $this->member)->minor)->toBe(50_000)
        ->and($this->ledger->balance(AccountCode::MemberSavings)->format())->toBe('KES 500.00');
});

it('keeps each member\'s sub-ledger separate', function (): void {
    $other = $this->createMember();

    $this->ledger->post($this->cashContribution($this->member, 10_000));
    $this->ledger->post($this->cashContribution($other, 25_000));
    $this->ledger->post($this->cashContribution($this->member, 5_000));

    expect($this->ledger->balance(AccountCode::MemberSavings, $this->member)->minor)->toBe(15_000)
        ->and($this->ledger->balance(AccountCode::MemberSavings, $other)->minor)->toBe(25_000)
        ->and($this->ledger->balance(AccountCode::MemberSavings)->minor)->toBe(40_000);
});

it('rejects entries that break the rules and writes nothing', function (Closure $lines, string $message): void {
    expect(fn () => $this->ledger->post(new EntryData(EntryType::Contribution, 'Bad', $lines($this->member))))
        ->toThrow(InvalidPosting::class, $message);

    expect(JournalEntry::query()->count())->toBe(0)
        ->and(JournalLine::query()->count())->toBe(0);
})->with([
    'unbalanced' => [fn (Membership $m): array => [
        LineData::debit(AccountCode::CashWithTreasurer, Money::ofMinor(100)),
        LineData::credit(AccountCode::MemberSavings, Money::ofMinor(90), $m),
    ], 'must be equal'],
    'a single line' => [fn (Membership $m): array => [
        LineData::debit(AccountCode::CashWithTreasurer, Money::ofMinor(100)),
    ], 'at least two lines'],
    'a zero line' => [fn (Membership $m): array => [
        LineData::debit(AccountCode::CashWithTreasurer, Money::zero()),
        LineData::credit(AccountCode::MemberSavings, Money::zero(), $m),
    ], 'exactly one positive side'],
    'a negative line' => [fn (Membership $m): array => [
        LineData::debit(AccountCode::CashWithTreasurer, Money::ofMinor(-100)),
        LineData::credit(AccountCode::MemberSavings, Money::ofMinor(-100), $m),
    ], 'exactly one positive side'],
    'no member on a sub-ledger account' => [fn (Membership $m): array => [
        LineData::debit(AccountCode::CashWithTreasurer, Money::ofMinor(100)),
        LineData::credit(AccountCode::MemberSavings, Money::ofMinor(100)),
    ], 'must name a member'],
    'a member on a group-level account' => [fn (Membership $m): array => [
        LineData::debit(AccountCode::CashWithTreasurer, Money::ofMinor(100), $m),
        LineData::credit(AccountCode::MemberSavings, Money::ofMinor(100), $m),
    ], 'must not name a member'],
]);

it('rejects a member from another group', function (): void {
    $otherGroup = $this->createGroupWithChart();
    $outsider = resolve(CurrentGroup::class)->run($otherGroup, fn () => $this->createMember());

    $this->ledger->post($this->cashContribution($outsider, 1_000));
})->throws(InvalidPosting::class, 'not in the current group');

it('returns the original entry when an idempotency key is replayed', function (): void {
    $first = $this->ledger->post($this->cashContribution($this->member, 20_000, 'mpesa:SGH4X2KD9P'));
    $second = $this->ledger->post($this->cashContribution($this->member, 20_000, 'mpesa:SGH4X2KD9P'));

    expect($second->id)->toBe($first->id)
        ->and(JournalEntry::query()->count())->toBe(1)
        ->and($this->ledger->balance(AccountCode::MemberSavings, $this->member)->minor)->toBe(20_000);
});

it('refuses to reuse an idempotency key for a different posting', function (): void {
    $this->ledger->post($this->cashContribution($this->member, 20_000, 'mpesa:SGH4X2KD9P'));
    $this->ledger->post($this->cashContribution($this->member, 99_000, 'mpesa:SGH4X2KD9P'));
})->throws(InvalidPosting::class, 'already used');

it('refuses a replayed key whose lines differ even when the total matches', function (): void {
    $other = $this->createMember();
    $this->ledger->post($this->cashContribution($this->member, 20_000, 'k-1'));

    $this->ledger->post($this->cashContribution($other, 20_000, 'k-1'));
})->throws(InvalidPosting::class, 'already used');

it('has the database refuse a line with both sides set', function (): void {
    $entry = $this->ledger->post($this->cashContribution($this->member, 1_000));

    DB::table('journal_lines')->insert([
        'id' => (string) Str::ulid(), 'group_id' => $this->group->id, 'journal_entry_id' => $entry->id,
        'account_id' => $entry->lines->first()->account_id, 'debit_minor' => 5, 'credit_minor' => 5,
    ]);
})->throws(QueryException::class);

it('lets two groups use the same idempotency key', function (): void {
    $this->ledger->post($this->cashContribution($this->member, 1_000, 'receipt-1'));

    $other = $this->createGroupWithChart();
    resolve(CurrentGroup::class)->run($other, function (): void {
        $member = $this->createMember();
        $this->ledger->post($this->cashContribution($member, 1_000, 'receipt-1'));

        expect(JournalEntry::query()->count())->toBe(1);
    });
});

it('reverses an entry with a mirror image that brings balances back', function (): void {
    $entry = $this->ledger->post($this->cashContribution($this->member, 30_000));

    $reversal = $this->ledger->reverse($entry, 'Recorded against the wrong member');

    expect($reversal->type)->toBe(EntryType::Reversal)
        ->and($reversal->reversal_of_id)->toBe($entry->id)
        ->and($reversal->description)->toContain('wrong member')
        ->and($entry->fresh()->reversedBy->id)->toBe($reversal->id)
        ->and($this->ledger->balance(AccountCode::CashWithTreasurer)->minor)->toBe(0)
        ->and($this->ledger->balance(AccountCode::MemberSavings, $this->member)->minor)->toBe(0);

    $original = $entry->lines->keyBy('account_id');
    foreach ($reversal->lines as $line) {
        expect($line->debit_minor)->toBe($original[$line->account_id]->credit_minor)
            ->and($line->credit_minor)->toBe($original[$line->account_id]->debit_minor);
    }
});

it('reverses an entry only once', function (): void {
    $entry = $this->ledger->post($this->cashContribution($this->member, 30_000));
    $this->ledger->reverse($entry, 'Mistake');

    $this->ledger->reverse($entry->fresh(), 'Again');
})->throws(InvalidPosting::class, 'already been reversed');

it('does not reverse a reversal', function (): void {
    $entry = $this->ledger->post($this->cashContribution($this->member, 30_000));
    $reversal = $this->ledger->reverse($entry, 'Mistake');

    $this->ledger->reverse($reversal, 'Undo');
})->throws(InvalidPosting::class, 'itself a reversal');

it('never updates or deletes ledger rows', function (Closure $change): void {
    $entry = $this->ledger->post($this->cashContribution($this->member, 30_000));

    $change($entry);
})->with([
    'update an entry' => [fn (JournalEntry $e) => $e->update(['description' => 'Edited'])],
    'delete an entry' => [fn (JournalEntry $e) => $e->delete()],
    'update a line' => [fn (JournalEntry $e) => $e->lines->first()->update(['debit_minor' => 1])],
    'delete a line' => [fn (JournalEntry $e) => $e->lines->first()->delete()],
])->throws(ImmutableLedgerRecord::class);

it('hides one group\'s entries from another', function (): void {
    $this->ledger->post($this->cashContribution($this->member, 30_000));
    $other = $this->createGroupWithChart();

    expect(resolve(CurrentGroup::class)->run($other, fn () => JournalEntry::query()->count()))->toBe(0)
        ->and(JournalEntry::query()->count())->toBe(1);
});

it('cannot post without a current group', function (): void {
    resolve(CurrentGroup::class)->forget();

    $this->ledger->post($this->cashContribution($this->member, 1_000));
})->throws(MissingCurrentGroup::class);

describe('ledger:verify', function (): void {
    it('passes on a healthy ledger', function (): void {
        $this->ledger->post($this->cashContribution($this->member, 30_000));

        $this->artisan('ledger:verify')->expectsOutputToContain('all good')->assertSuccessful();
    });

    it('reports drift in the balances projection and repairs it', function (): void {
        $this->ledger->post($this->cashContribution($this->member, 30_000));
        DB::table('balances')->where('member_key', $this->member->id)->update(['balance_minor' => 1]);

        $this->artisan('ledger:verify')->expectsOutputToContain('drifted')->assertFailed();
        $this->artisan('ledger:verify --repair')->expectsOutputToContain('Rebuilt')->assertSuccessful();
        $this->artisan('ledger:verify')->assertSuccessful();

        expect($this->ledger->balance(AccountCode::MemberSavings, $this->member)->minor)->toBe(30_000);
    });

    it('reports an entry whose lines do not balance', function (): void {
        $entry = $this->ledger->post($this->cashContribution($this->member, 30_000));
        DB::table('journal_lines')->where('journal_entry_id', $entry->id)->where('debit_minor', '>', 0)
            ->update(['debit_minor' => 29_000]);

        $this->artisan('ledger:verify --repair')->expectsOutputToContain('does not balance')->assertFailed();
    });
});
