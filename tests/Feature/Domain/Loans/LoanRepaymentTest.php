<?php

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Loans\Actions\ApplyLoanPenalties;
use App\Domain\Loans\Actions\RecordLoanRepayment;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\LoanEligibility;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanInstallment;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-31 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    $this->chair = $this->createMember(MembershipRole::Chairperson);
    $this->borrower = $this->createMember();
    $this->guarantor = $this->createMember();
    $this->saveFor($this->borrower, 2_000_000);
    $this->saveFor($this->guarantor, 3_000_000);
    $this->ledger = resolve(LedgerService::class);
    // KES 30,000 flat at 1% for 3 months: 10,000 principal + 300 interest due on 28 Feb, 31 Mar and 30 Apr.
    $this->loan = $this->activeLoan($this->loanProduct(), $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]], $this->treasurer, $this->chair, $this->treasurer, '2026-01-31');
});

/**
 * @return list<array{int, int, int}> penalty, interest and principal paid on each installment
 */
function paidSoFar(Loan $loan): array
{
    return $loan->installments()->get()->map(fn (LoanInstallment $i): array => [
        $i->penalty_paid_minor->minor, $i->interest_paid_minor->minor, $i->principal_paid_minor->minor,
    ])->all();
}

it('pays an installment on time: interest first, then principal', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-02-28 18:00', 'Africa/Nairobi'));
    $repayment = resolve(RecordLoanRepayment::class)->handle($this->loan, Money::parse('10300'), PaymentMethod::Cash, CarbonImmutable::parse('2026-02-28'), $this->treasurer);

    expect([$repayment->penalty_minor->minor, $repayment->interest_minor->minor, $repayment->principal_minor->minor])->toBe([0, 30_000, 1_000_000])
        ->and(paidSoFar($this->loan))->toBe([[0, 30_000, 1_000_000], [0, 0, 0], [0, 0, 0]])
        ->and($this->loan->installments()->first()->paid_on->toDateString())->toBe('2026-02-28')
        ->and($this->ledger->balance(AccountCode::LoansReceivable, $this->borrower)->minor)->toBe(2_000_000)
        ->and($this->ledger->balance(AccountCode::InterestIncome)->minor)->toBe(30_000);

    $this->expectSoundLedger();
});

it('takes penalties, then interest, then principal from what has fallen due, oldest first', function (): void {
    // Nothing paid in February or March; both installments are penalised after 5 days' grace.
    $this->travelTo(CarbonImmutable::parse('2026-04-07 09:00', 'Africa/Nairobi'));
    resolve(ApplyLoanPenalties::class)->handle(CarbonImmutable::parse('2026-04-07'));

    // 10% of 10,300 = 1,030 on each.
    expect($this->loan->installments()->pluck('penalty_minor')->map->minor->all())->toBe([103_000, 103_000, 0]);

    $repayment = resolve(RecordLoanRepayment::class)->handle($this->loan, Money::parse('12000'), PaymentMethod::Mpesa, CarbonImmutable::parse('2026-04-07'));

    // 2,060 of penalties, 600 of interest, then 9,340 of principal on the oldest installment.
    expect([$repayment->penalty_minor->minor, $repayment->interest_minor->minor, $repayment->principal_minor->minor])->toBe([206_000, 60_000, 934_000])
        ->and(paidSoFar($this->loan))->toBe([[103_000, 30_000, 934_000], [103_000, 30_000, 0], [0, 0, 0]]);

    $entry = JournalEntry::query()->with('lines.account')->findOrFail($repayment->journal_entry_id);

    expect($entry->type)->toBe(EntryType::LoanRepayment)
        ->and($entry->lines->mapWithKeys(fn ($line): array => [$line->account->code => $line->debit_minor - $line->credit_minor])->all())
        ->toEqual(['1000' => 1_200_000, '4100' => -206_000, '4000' => -60_000, '1100' => -934_000]); // any line order

    $this->expectSoundLedger();
});

it('puts an early payment on the next installments, interest before principal', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-02-10 09:00', 'Africa/Nairobi'));
    $repayment = resolve(RecordLoanRepayment::class)->handle($this->loan, Money::parse('15000'), PaymentMethod::Cash, CarbonImmutable::parse('2026-02-10'));

    expect([$repayment->interest_minor->minor, $repayment->principal_minor->minor])->toBe([60_000, 1_440_000])
        ->and(paidSoFar($this->loan))->toBe([[0, 30_000, 1_000_000], [0, 30_000, 440_000], [0, 0, 0]]);
});

it('marks the loan repaid with the last cent, freeing the guarantor', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-03-01 09:00', 'Africa/Nairobi'));
    $repay = resolve(RecordLoanRepayment::class);
    $repay->handle($this->loan, Money::parse('20000'), PaymentMethod::Cash, CarbonImmutable::parse('2026-03-01'));

    expect($this->loan->refresh()->status)->toBe(LoanStatus::Active)
        ->and(resolve(LoanEligibility::class)->freeSavings($this->guarantor)->minor)->toBe(2_000_000);

    $repay->handle($this->loan, Money::parse('10900'), PaymentMethod::Cash, CarbonImmutable::parse('2026-03-01'));

    expect($this->loan->refresh()->status)->toBe(LoanStatus::Repaid)
        ->and($this->loan->repaid_at)->not->toBeNull()
        ->and($this->ledger->balance(AccountCode::LoansReceivable, $this->borrower)->isZero())->toBeTrue()
        ->and($this->ledger->balance(AccountCode::InterestIncome)->minor)->toBe(90_000)
        ->and(resolve(LoanEligibility::class)->freeSavings($this->guarantor)->minor)->toBe(3_000_000)
        ->and(fn () => $repay->handle($this->loan, Money::parse('1'), PaymentMethod::Cash, CarbonImmutable::parse('2026-03-01')))->toThrow(InvalidLoan::class, 'while it is repaid');

    $this->expectSoundLedger();
});

it('refuses more than is owed, nothing, a future date and a date before the payout', function (): void {
    $repay = resolve(RecordLoanRepayment::class);

    expect(fn () => $repay->handle($this->loan, Money::parse('30900.01'), PaymentMethod::Cash, CarbonImmutable::parse('2026-01-31')))->toThrow(InvalidLoan::class, 'more than the KES 30,900.00 still owed')
        ->and(fn () => $repay->handle($this->loan, Money::zero(), PaymentMethod::Cash, CarbonImmutable::parse('2026-01-31')))->toThrow(InvalidLoan::class, 'more than zero')
        ->and(fn () => $repay->handle($this->loan, Money::parse('100'), PaymentMethod::Cash, CarbonImmutable::parse('2026-02-01')))->toThrow(InvalidLoan::class, 'in the future')
        ->and(fn () => $repay->handle($this->loan, Money::parse('100'), PaymentMethod::Cash, CarbonImmutable::parse('2026-01-30')))->toThrow(InvalidLoan::class, 'before the loan was paid out');
});

it('moves a held M-Pesa receipt from unallocated receipts onto the loan', function (): void {
    // The paybill received 5,000 that matched no one (Payments, SPEC §10).
    $this->ledger->post(new EntryData(
        type: EntryType::UnmatchedReceipt,
        description: 'Unmatched M-Pesa receipt',
        lines: [LineData::debit(AccountCode::MpesaPaybill, Money::parse('5000')), LineData::credit(AccountCode::UnallocatedReceipts, Money::parse('5000'))],
    ));

    $repayment = resolve(RecordLoanRepayment::class)->handle($this->loan, Money::parse('5000'), PaymentMethod::Mpesa, CarbonImmutable::parse('2026-01-31'), $this->treasurer, fromSuspense: true);

    expect($repayment->from_suspense)->toBeTrue()
        ->and(JournalEntry::query()->findOrFail($repayment->journal_entry_id)->type)->toBe(EntryType::ReceiptAllocated)
        ->and($this->ledger->balance(AccountCode::UnallocatedReceipts)->isZero())->toBeTrue()
        ->and(fn () => resolve(RecordLoanRepayment::class)->handle($this->loan, Money::parse('1'), PaymentMethod::Cash, CarbonImmutable::parse('2026-01-31'), fromSuspense: true))
        ->toThrow(InvalidLoan::class, 'Only an M-Pesa receipt');

    $this->expectSoundLedger();
});
