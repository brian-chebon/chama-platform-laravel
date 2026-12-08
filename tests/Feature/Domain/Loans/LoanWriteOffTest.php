<?php

declare(strict_types=1);

use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Loans\Actions\DecideLoanWriteOff;
use App\Domain\Loans\Actions\MarkLoanDefaulted;
use App\Domain\Loans\Actions\RecordLoanRepayment;
use App\Domain\Loans\Actions\RequestLoanWriteOff;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\LoanEligibility;
use App\Domain\Notifications\Messages\GuaranteeCalled;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

// Defaulting and writing off a loan (SPEC §7): an official marks it defaulted at 90 days late, then two officials write
// off what is left, taking the guarantors' pledges from their savings first when asked.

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
    // KES 30,000 flat at 1% for 3 months: 10,000 principal + 300 interest due on 28 Feb, 31 Mar and 30 Apr. The
    // guarantor pledged 10,000.
    $this->loan = $this->activeLoan($this->loanProduct(), $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]], $this->treasurer, $this->chair, $this->treasurer, '2026-01-31');

    $this->defaultOn = function (string $day): void {
        $this->travelTo(CarbonImmutable::parse("{$day} 09:00", 'Africa/Nairobi'));
        resolve(MarkLoanDefaulted::class)->handle($this->loan, $this->chair);
        $this->loan->refresh();
    };
});

it('marks a loan defaulted only when its oldest unpaid installment is 90 days late', function (): void {
    // 28 February + 89 days.
    $this->travelTo(CarbonImmutable::parse('2026-05-28 09:00', 'Africa/Nairobi'));

    expect(fn () => resolve(MarkLoanDefaulted::class)->handle($this->loan, $this->chair))
        ->toThrow(InvalidLoan::class, 'A loan can be marked defaulted when a payment is 90 days late; this one is 89.');
    expect(fn () => resolve(MarkLoanDefaulted::class)->handle($this->loan, $this->guarantor))
        ->toThrow(InvalidLoan::class, 'Only an official can do that.');

    ($this->defaultOn)('2026-05-29');

    expect($this->loan->status)->toBe(LoanStatus::Defaulted)
        ->and($this->loan->defaulted_on->toDateString())->toBe('2026-05-29')
        // Nothing is posted: the borrower still owes it all, and can still pay.
        ->and($this->ledger->balance(AccountCode::LoansReceivable, $this->borrower)->minor)->toBe(3_000_000);

    resolve(RecordLoanRepayment::class)->handle($this->loan, Money::parse('1000'), PaymentMethod::Cash, CarbonImmutable::parse('2026-05-29'), $this->treasurer);

    expect(fn () => resolve(MarkLoanDefaulted::class)->handle($this->loan, $this->chair))
        ->toThrow(InvalidLoan::class, "A loan can't be marked defaulted while it is defaulted.");
});

it('takes the pledge from the guarantor, writes off the rest, and frees the pledge', function (): void {
    // The first installment is paid; the second (31 March) is 91 days late on 30 June.
    $this->travelTo(CarbonImmutable::parse('2026-02-28 12:00', 'Africa/Nairobi'));
    resolve(RecordLoanRepayment::class)->handle($this->loan, Money::parse('10300'), PaymentMethod::Cash, CarbonImmutable::parse('2026-02-28'), $this->treasurer);
    ($this->defaultOn)('2026-06-30');

    $approval = resolve(RequestLoanWriteOff::class)->handle($this->loan, $this->chair, 'No payment since February; the borrower has left Nairobi', true);

    expect(fn () => resolve(DecideLoanWriteOff::class)->handle($approval, $this->chair, true))
        ->toThrow(ApprovalRefused::class);
    expect(fn () => resolve(RequestLoanWriteOff::class)->handle($this->loan, $this->treasurer, 'Again', false))
        ->toThrow(ApprovalRefused::class);

    resolve(DecideLoanWriteOff::class)->handle($approval, $this->treasurer, true, 'Agreed at the June meeting');
    $this->loan->refresh();

    // 20,000 principal owed: 10,000 from the guarantor's savings, 10,000 lost. The 600 of unpaid interest was never
    // income, so nothing is reversed.
    expect($this->loan->status)->toBe(LoanStatus::WrittenOff)
        ->and($this->loan->written_off_on->toDateString())->toBe('2026-06-30')
        ->and($this->loan->recovered_minor->minor)->toBe(1_000_000)
        ->and($this->loan->written_off_minor->minor)->toBe(1_000_000)
        ->and($this->ledger->balance(AccountCode::LoansReceivable, $this->borrower)->minor)->toBe(0)
        ->and($this->ledger->balance(AccountCode::MemberSavings, $this->guarantor)->minor)->toBe(2_000_000)
        ->and($this->ledger->balance(AccountCode::LoanLosses)->minor)->toBe(1_000_000)
        ->and($this->ledger->balance(AccountCode::InterestIncome)->minor)->toBe(30_000)
        ->and(resolve(LoanEligibility::class)->locked($this->guarantor)->minor)->toBe(0);

    $this->expectSoundLedger();
});

it('leaves the guarantors alone when not asked, and a rejection leaves the loan defaulted', function (): void {
    ($this->defaultOn)('2026-05-29');

    $first = resolve(RequestLoanWriteOff::class)->handle($this->loan, $this->chair, 'Unreachable', false);
    resolve(DecideLoanWriteOff::class)->handle($first, $this->treasurer, false, 'Try the guarantor first');

    expect($this->loan->refresh()->status)->toBe(LoanStatus::Defaulted);

    $second = resolve(RequestLoanWriteOff::class)->handle($this->loan, $this->treasurer, 'Still unreachable', false);
    resolve(DecideLoanWriteOff::class)->handle($second, $this->chair, true);

    expect($this->loan->refresh()->status)->toBe(LoanStatus::WrittenOff)
        ->and($this->loan->recovered_minor->minor)->toBe(0)
        ->and($this->loan->written_off_minor->minor)->toBe(3_000_000)
        ->and($this->ledger->balance(AccountCode::MemberSavings, $this->guarantor)->minor)->toBe(3_000_000)
        ->and($this->ledger->balance(AccountCode::LoanLosses)->minor)->toBe(3_000_000);

    $this->expectSoundLedger();
});

it('tells the guarantor when the write-off is asked and again when their savings are taken', function (): void {
    Notification::fake();
    ($this->defaultOn)('2026-05-29');

    $approval = resolve(RequestLoanWriteOff::class)->handle($this->loan, $this->chair, 'Unreachable', true);

    // The pledge (10,000) is less than the 30,000 owed, so that is the most that could be taken.
    Notification::assertSentTo($this->guarantor->user, GuaranteeCalled::class, fn (GuaranteeCalled $n): bool => ! $n->taken
        && $n->amount === 'KES 10,000.00'
        && $n->borrower === $this->borrower->user->name
        && $n->toSms() === "{$n->groupName}: Your guarantee may be called. An official asked to write off the loan to {$n->borrower} and recover it from the guarantors. If a second official agrees, up to KES 10,000.00 of your savings will be taken.");
    Notification::assertNotSentTo($this->borrower->user, GuaranteeCalled::class);

    resolve(DecideLoanWriteOff::class)->handle($approval, $this->treasurer, true);

    Notification::assertSentTo($this->guarantor->user, GuaranteeCalled::class, fn (GuaranteeCalled $n): bool => $n->taken && $n->amount === 'KES 10,000.00');
    Notification::assertSentToTimes($this->guarantor->user, GuaranteeCalled::class, 2);
});

it('tells the guarantors nothing when they are not asked to pay', function (): void {
    Notification::fake();
    ($this->defaultOn)('2026-05-29');

    $approval = resolve(RequestLoanWriteOff::class)->handle($this->loan, $this->chair, 'Unreachable', false);
    resolve(DecideLoanWriteOff::class)->handle($approval, $this->treasurer, true);

    Notification::assertNotSentTo($this->guarantor->user, GuaranteeCalled::class);
});

it('writes off only a defaulted loan, and never with the borrower deciding', function (): void {
    expect(fn () => resolve(RequestLoanWriteOff::class)->handle($this->loan, $this->chair, 'Too early', true))
        ->toThrow(InvalidLoan::class, "A loan can't be written off while it is active.");

    ($this->defaultOn)('2026-05-29');

    expect(fn () => resolve(RequestLoanWriteOff::class)->handle($this->loan, $this->borrower, 'Mine', true))
        ->toThrow(InvalidLoan::class, "The borrower can't take part in deciding their own loan.");
});
