<?php

use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Shared\Money;
use Tests\Concerns\InteractsWithGroups;

uses(InteractsWithGroups::class);

/**
 * Generated postings from SPEC §4's posting table, with a fixed seed so a failure can be replayed.
 */
it('keeps every invariant over hundreds of generated postings', function (int $seed): void {
    mt_srand($seed);
    $this->actingInGroup($this->createGroupWithChart());
    $ledger = resolve(LedgerService::class);
    $members = collect(range(1, 6))->map(fn () => $this->createMember());
    $amount = fn (): Money => Money::ofMinor(mt_rand(1, 5_000_000));
    $member = fn (): Membership => $members[mt_rand(0, $members->count() - 1)];
    $cashAccount = fn (): AccountCode => mt_rand(0, 1) === 0 ? AccountCode::MpesaPaybill : AccountCode::CashWithTreasurer;

    $generators = [
        fn (): array => [EntryType::Contribution, [
            LineData::debit($cashAccount(), $a = $amount()), LineData::credit(AccountCode::MemberSavings, $a, $member()),
        ]],
        fn (): array => [EntryType::FineCharged, [
            LineData::debit(AccountCode::FinesReceivable, $a = $amount(), $member()), LineData::credit(AccountCode::FinesIncome, $a),
        ]],
        fn (): array => [EntryType::LoanDisbursed, [
            LineData::debit(AccountCode::LoansReceivable, $a = $amount(), $member()), LineData::credit($cashAccount(), $a),
        ]],
        function () use ($amount, $member): array {
            // A repayment split three ways, as the allocation order in SPEC §7 produces.
            [$penalty, $interest, $principal] = [$amount(), $amount(), $amount()];
            $m = $member();

            return [EntryType::LoanRepayment, [
                LineData::debit(AccountCode::MpesaPaybill, $penalty->plus($interest)->plus($principal)),
                LineData::credit(AccountCode::FinesIncome, $penalty),
                LineData::credit(AccountCode::InterestIncome, $interest),
                LineData::credit(AccountCode::LoansReceivable, $principal, $m),
            ]];
        },
        fn (): array => [EntryType::MerryGoRoundPayout, [
            LineData::debit(AccountCode::MerryGoRoundPot, $a = $amount(), $member()), LineData::credit($cashAccount(), $a),
        ]],
        fn (): array => [EntryType::MpesaCharges, [
            LineData::debit(AccountCode::MpesaCharges, $a = Money::ofMinor(mt_rand(100, 10_000))), LineData::credit(AccountCode::MpesaPaybill, $a),
        ]],
        fn (): array => [EntryType::UnmatchedReceipt, [
            LineData::debit(AccountCode::MpesaPaybill, $a = $amount()), LineData::credit(AccountCode::UnallocatedReceipts, $a),
        ]],
    ];

    $posted = [];
    for ($i = 0; $i < 300; $i++) {
        [$type, $lines] = $generators[mt_rand(0, count($generators) - 1)]();
        $posted[] = $ledger->post(new EntryData($type, "Generated #{$i}", $lines, idempotencyKey: "gen-{$seed}-{$i}"));

        // Replay some keys and reverse some entries along the way.
        if (mt_rand(1, 10) === 1) {
            $ledger->post(new EntryData($type, "Generated #{$i}", $lines, idempotencyKey: "gen-{$seed}-{$i}"));
        }
        $target = $posted[array_rand($posted)];
        if (mt_rand(1, 15) === 1 && ! $target->reversedBy()->exists()) {
            $ledger->reverse($target, 'Generated correction');
        }
    }

    $verifier = resolve(LedgerVerifier::class);

    expect($verifier->unbalancedEntries())->toBe([])
        ->and($verifier->trialBalanceMinor())->toBe(0)
        ->and($verifier->drift())->toBe([]);

    // The member sub-ledgers add up to the account total.
    $sumOfMembers = $members->sum(fn (Membership $m) => $ledger->balance(AccountCode::MemberSavings, $m)->minor);
    expect($sumOfMembers)->toBe($ledger->balance(AccountCode::MemberSavings)->minor);

    // Every entry balances on its own.
    JournalEntry::query()->with('lines')->each(function (JournalEntry $entry): void {
        expect($entry->lines->sum('debit_minor'))->toBe($entry->lines->sum('credit_minor'));
    });
})->with([7, 42, 2026]);
