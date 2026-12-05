<?php

declare(strict_types=1);

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Actions\PayFine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Reports\FinancialStatements;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

// The group's statements (SPEC §19), read from the journal: every one must agree with the double entry.

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    $this->chair = $this->createMember(MembershipRole::Chairperson);
    $this->borrower = $this->createMember();
    $this->guarantor = $this->createMember();
    $this->saveFor($this->borrower, 2_000_000);
    $this->saveFor($this->guarantor, 3_000_000);

    // KES 30,000 lent on 31 January, with its 1% fee; nothing repaid since.
    $this->travelTo(CarbonImmutable::parse('2026-01-31 09:00', 'Africa/Nairobi'));
    $this->loan = $this->activeLoan($this->loanProduct(), $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]], $this->treasurer, $this->chair, $this->treasurer, '2026-01-31');

    // A KES 500 fine in April, KES 200 of it paid in cash.
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $fine = resolve(ChargeFine::class)->handle($this->guarantor, Money::parse('500'), 'Late', CarbonImmutable::parse('2026-04-05'), $this->chair);
    resolve(PayFine::class)->handle($fine, Money::parse('200'), PaymentMethod::Cash, CarbonImmutable::parse('2026-04-10'), $this->treasurer);

    $this->statements = resolve(FinancialStatements::class);
});

/**
 * @param  list<array{code: string, name: string, amount: Money}>  $rows
 */
function amountOf(array $rows, string $code): int
{
    foreach ($rows as $row) {
        if ($row['code'] === $code) {
            return $row['amount']->minor;
        }
    }

    throw new RuntimeException("No account {$code}");
}

it('balances the trial balance, and leaves out what came after the day asked', function (): void {
    $today = $this->statements->trialBalance(CarbonImmutable::parse('2026-04-10'));
    $january = $this->statements->trialBalance(CarbonImmutable::parse('2026-01-30'));

    expect($today['debit']->equals($today['credit']))->toBeTrue()
        ->and($today['debit']->isPositive())->toBeTrue()
        ->and(collect($today['rows'])->firstWhere('code', '1100')['debit']->minor)->toBe(3_000_000)
        // Before the loan: only the savings, KES 50,000 each side.
        ->and($january['debit']->minor)->toBe(5_000_000)
        ->and($january['credit']->minor)->toBe(5_000_000)
        ->and(collect($january['rows'])->firstWhere('code', '1100')['debit']->isZero())->toBeTrue();
});

it('counts income in the period it was posted, cash basis', function (): void {
    $april = $this->statements->incomeStatement(CarbonImmutable::parse('2026-04-01'), CarbonImmutable::parse('2026-04-30'));
    $year = $this->statements->incomeStatement(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));

    expect(amountOf($april['income'], '4100'))->toBe(50_000)
        ->and(amountOf($april['income'], '4200'))->toBe(0)
        ->and(amountOf($year['income'], '4200'))->toBe(30_000)
        ->and($year['total_income']->minor)->toBe(80_000)
        ->and($year['surplus']->equals($year['total_income']->minus($year['total_expenses'])))->toBeTrue();
});

it('balances the balance sheet: assets equal liabilities, equity and the surplus', function (): void {
    $sheet = $this->statements->balanceSheet(CarbonImmutable::parse('2026-04-10'));

    expect($sheet['total_assets']->equals($sheet['total_funding']))->toBeTrue()
        ->and(amountOf($sheet['liabilities'], '2000'))->toBe(5_000_000)
        ->and(amountOf($sheet['assets'], '1200'))->toBe(30_000)
        ->and($sheet['surplus_to_date']->minor)->toBe(80_000);
});

it('puts a loan at risk once an installment is more than 30 days overdue (PAR30)', function (): void {
    $march = $this->statements->loanPortfolio(CarbonImmutable::parse('2026-03-15'));
    $april = $this->statements->loanPortfolio(CarbonImmutable::parse('2026-04-10'));

    expect($march['loans'])->toBe(1)
        ->and($march['outstanding']->minor)->toBe(3_000_000)
        ->and($march['par30_bp'])->toBe(0)
        ->and($april['at_risk']->minor)->toBe(3_000_000)
        ->and($april['par30_bp'])->toBe(10_000);
});
