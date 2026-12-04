<?php

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Loans\Actions\ApplyLoanPenalties;
use App\Domain\Loans\Actions\RecordLoanRepayment;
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
    // First installment of 10,300 due 28 Feb; 5 days' grace ends 5 March.
    $this->loan = $this->activeLoan($this->loanProduct(), $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]], $this->treasurer, $this->chair, $this->treasurer, '2026-01-31');
    $this->first = fn (): LoanInstallment => $this->loan->installments()->firstOrFail();
});

it('waits until the grace days have ended', function (): void {
    expect(resolve(ApplyLoanPenalties::class)->handle(CarbonImmutable::parse('2026-03-05')))->toBe(0)
        ->and(($this->first)()->penalty_minor->isZero())->toBeTrue();
});

it('charges once, on what is unpaid, dated the day after the grace', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-03-02 09:00', 'Africa/Nairobi'));
    resolve(RecordLoanRepayment::class)->handle($this->loan, Money::parse('300'), PaymentMethod::Cash, CarbonImmutable::parse('2026-03-02'));
    $this->travelTo(CarbonImmutable::parse('2026-03-06 09:00', 'Africa/Nairobi'));

    $penalties = resolve(ApplyLoanPenalties::class);

    expect($penalties->handle(CarbonImmutable::parse('2026-03-06')))->toBe(1)
        ->and(($this->first)()->penalty_minor->minor)->toBe(100_000) // 10% of the 10,000 still unpaid
        ->and(($this->first)()->penalty_charged_on->toDateString())->toBe('2026-03-06')
        ->and($penalties->handle(CarbonImmutable::parse('2026-03-07')))->toBe(0)
        ->and(($this->first)()->penalty_minor->minor)->toBe(100_000);
});

it('leaves a paid installment alone', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-02-28 09:00', 'Africa/Nairobi'));
    resolve(RecordLoanRepayment::class)->handle($this->loan, Money::parse('10300'), PaymentMethod::Cash, CarbonImmutable::parse('2026-02-28'));

    expect(resolve(ApplyLoanPenalties::class)->handle(CarbonImmutable::parse('2026-04-30')))->toBe(1) // only March's
        ->and(($this->first)()->penalty_minor->isZero())->toBeTrue();
});

it('runs for every group from the scheduler', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-03-06 07:00', 'Africa/Nairobi'));

    $this->artisan('loans:penalties')->expectsOutput('Penalised 1 installment(s).')->assertSuccessful();
    // February's is already charged; March's grace ended on 5 April; April's isn't due yet.
    $this->artisan('loans:penalties', ['--date' => '2026-04-30'])->expectsOutput('Penalised 1 installment(s).')->assertSuccessful();
});
