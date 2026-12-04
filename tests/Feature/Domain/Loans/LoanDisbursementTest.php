<?php

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Loans\Actions\DisburseLoan;
use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\LoanInstallment;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    $this->chair = $this->createMember(MembershipRole::Chairperson);
    $this->borrower = $this->createMember();
    $this->guarantor = $this->createMember();
    $this->saveFor($this->borrower, 20_000_000);
    $this->saveFor($this->guarantor, 3_000_000);
    $this->ledger = resolve(LedgerService::class);
});

it('pays out the principal less the fee and starts the schedule a month later', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-31 09:00', 'Africa/Nairobi'));
    $loan = $this->activeLoan($this->loanProduct(), $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]], $this->treasurer, $this->chair, $this->treasurer, '2026-01-31');

    expect($loan->status)->toBe(LoanStatus::Active)
        ->and($loan->disbursed_on->toDateString())->toBe('2026-01-31')
        ->and($loan->disbursement_method)->toBe(PaymentMethod::Cash)
        ->and($loan->installments->pluck('due_on')->map->toDateString()->all())->toBe(['2026-02-28', '2026-03-31', '2026-04-30'])
        ->and($loan->installments->sum(fn (LoanInstallment $i): int => $i->principal_minor->minor))->toBe(3_000_000)
        ->and($loan->installments->sum(fn (LoanInstallment $i): int => $i->interest_minor->minor))->toBe(90_000);

    // Cash in from savings 23,000,000; out 3,000,000; fee 30,000 kept.
    expect($this->ledger->balance(AccountCode::LoansReceivable, $this->borrower)->minor)->toBe(3_000_000)
        ->and($this->ledger->balance(AccountCode::CashWithTreasurer)->minor)->toBe(23_000_000 - 3_000_000 + 30_000)
        ->and($this->ledger->balance(AccountCode::FeesIncome)->minor)->toBe(30_000)
        ->and(JournalEntry::query()->where('type', EntryType::LoanDisbursed)->count())->toBe(1)
        ->and(JournalEntry::query()->where('type', EntryType::ProcessingFee)->count())->toBe(1);

    $this->expectSoundLedger();
});

it('books no fee entry when the product has none, and pays out through M-Pesa', function (): void {
    $loan = $this->approvedLoan($this->loanProduct(['fee_bp' => null]), $this->borrower, 1_000_000, [[$this->guarantor, 1_000_000]], $this->treasurer, $this->chair);
    resolve(DisburseLoan::class)->handle($loan, $this->treasurer, PaymentMethod::Mpesa, CarbonImmutable::parse('2026-04-10'));

    expect($loan->refresh()->fee_entry_id)->toBeNull()
        ->and($this->ledger->balance(AccountCode::MpesaPaybill)->minor)->toBe(-1_000_000);
});

it('never pays out before the approval day', function (): void {
    $approved = $this->approvedLoan($this->loanProduct(), $this->borrower, 1_000_000, [[$this->guarantor, 1_000_000]], $this->treasurer, $this->chair);

    expect(fn () => resolve(DisburseLoan::class)->handle($approved, $this->treasurer, PaymentMethod::Cash, CarbonImmutable::parse('2026-04-09')))
        ->toThrow(InvalidLoan::class, 'before the day it was approved');
});

it('only pays out an approved loan, never into the future', function (): void {
    $submitted = $this->submittedLoan($this->loanProduct(), $this->borrower, 1_000_000, [[$this->guarantor, 1_000_000]]);

    expect(fn () => resolve(DisburseLoan::class)->handle($submitted, $this->treasurer, PaymentMethod::Cash, CarbonImmutable::parse('2026-04-10')))
        ->toThrow(InvalidLoan::class, "can't be disbursed while it is submitted");

    $approved = $this->approvedLoan($this->loanProduct(['name' => 'Emergency']), $this->borrower, 1_000_000, [[$this->guarantor, 1_000_000]], $this->treasurer, $this->chair);

    expect(fn () => resolve(DisburseLoan::class)->handle($approved, $this->treasurer, PaymentMethod::Cash, CarbonImmutable::parse('2026-04-11')))
        ->toThrow(InvalidLoan::class, 'in the future');
});

it('reproduces every shared test vector on a disbursed loan', function (array $case): void {
    $product = $this->loanProduct([
        'name' => $case['id'],
        'interest_method' => InterestMethod::from($case['method']),
        'term_months' => $case['term_months'],
        'savings_multiple_bp' => 100_000,
        'fee_bp' => null,
        'guarantors_required' => 0,
    ]);
    // Some vectors stress the maths with rates no product may offer (up to 50% a month), so set it past the check.
    $product->forceFill(['rate_bp' => $case['rate_bp']])->save();
    $this->saveFor($this->borrower, intdiv($case['principal_minor'], 10) + 1);
    $loan = $this->activeLoan($product, $this->borrower, $case['principal_minor'], [], $this->treasurer, $this->chair, $this->treasurer, '2026-04-10');

    $rows = $loan->installments->map(fn (LoanInstallment $i): array => [
        'n' => $i->number,
        'principal_minor' => $i->principal_minor->minor,
        'interest_minor' => $i->interest_minor->minor,
    ])->all();

    expect($rows)->toBe(array_map(fn (array $r): array => ['n' => $r['n'], 'principal_minor' => $r['principal_minor'], 'interest_minor' => $r['interest_minor']], $case['expected']['rows']));
})->with(function (): array {
    $vectors = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/docs/loan-test-vectors.json'), true, flags: JSON_THROW_ON_ERROR);

    return array_combine(array_column($vectors['cases'], 'id'), array_map(fn (array $c): array => [$c], $vectors['cases']));
});
