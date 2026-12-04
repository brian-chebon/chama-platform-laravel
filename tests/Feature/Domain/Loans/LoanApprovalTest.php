<?php

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Actions\RequestFineWaiver;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Loans\Actions\CancelLoan;
use App\Domain\Loans\Actions\DecideLoanApproval;
use App\Domain\Loans\Actions\RequestLoanApproval;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    $this->chair = $this->createMember(MembershipRole::Chairperson);
    $this->secretary = $this->createMember(MembershipRole::Secretary);
    $this->borrower = $this->createMember();
    $this->guarantor = $this->createMember();
    $this->saveFor($this->borrower, 2_000_000);
    $this->saveFor($this->guarantor, 3_000_000);
    $this->loan = $this->submittedLoan($this->loanProduct(), $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]]);
});

it('needs one official to recommend and another to approve', function (): void {
    $approval = resolve(RequestLoanApproval::class)->handle($this->loan, $this->treasurer, 'Good record, purpose checked');

    expect($approval->action)->toBe(ApprovalAction::LoanApproval)
        ->and($this->loan->refresh()->status)->toBe(LoanStatus::Submitted)
        ->and(fn () => resolve(DecideLoanApproval::class)->handle($approval, $this->treasurer, true))->toThrow(ApprovalRefused::class);

    $decided = resolve(DecideLoanApproval::class)->handle($approval, $this->chair, true, 'Agreed');

    expect($decided->status)->toBe(ApprovalStatus::Approved)
        ->and($decided->checker_id)->toBe($this->chair->id)
        ->and($this->loan->refresh()->status)->toBe(LoanStatus::Approved)
        ->and($this->loan->decided_at)->not->toBeNull();
});

it('closes the loan when the second official rejects it', function (): void {
    $approval = resolve(RequestLoanApproval::class)->handle($this->loan, $this->treasurer, 'Recommended');
    resolve(DecideLoanApproval::class)->handle($approval, $this->secretary, false, 'Purpose not clear');

    expect($this->loan->refresh()->status)->toBe(LoanStatus::Rejected)
        ->and($approval->refresh()->status)->toBe(ApprovalStatus::Rejected);
});

it('keeps an official borrower out of their own decision', function (): void {
    $this->saveFor($this->chair, 2_000_000);
    $own = $this->submittedLoan($this->loanProduct(['name' => 'Emergency']), $this->chair, 100_000, [[$this->guarantor, 100_000]]);

    expect(fn () => resolve(RequestLoanApproval::class)->handle($own, $this->chair, 'Mine'))->toThrow(InvalidLoan::class, 'own loan');

    $approval = resolve(RequestLoanApproval::class)->handle($own, $this->treasurer, 'Recommended');

    expect(fn () => resolve(DecideLoanApproval::class)->handle($approval, $this->chair, true))->toThrow(InvalidLoan::class, 'own loan')
        ->and($approval->refresh()->status)->toBe(ApprovalStatus::Pending);
});

it('checks the rules again on approval', function (): void {
    $approval = resolve(RequestLoanApproval::class)->handle($this->loan, $this->treasurer, 'Recommended');
    // The guarantor leaves the group between the recommendation and the decision.
    $this->guarantor->forceFill(['status' => MembershipStatus::Exited])->save();

    expect(fn () => resolve(DecideLoanApproval::class)->handle($approval, $this->chair, true))->toThrow(InvalidLoan::class, 'no longer an active member')
        ->and($this->loan->refresh()->status)->toBe(LoanStatus::Submitted)
        ->and($approval->refresh()->status)->toBe(ApprovalStatus::Pending);
});

it('only sends a submitted loan for approval, once at a time', function (): void {
    resolve(RequestLoanApproval::class)->handle($this->loan, $this->treasurer, 'Recommended');

    expect(fn () => resolve(RequestLoanApproval::class)->handle($this->loan, $this->secretary, 'Again'))->toThrow(ApprovalRefused::class, 'already waiting');

    $draft = $this->draftLoan($this->loanProduct(['name' => 'Emergency']), $this->borrower, 100_000);

    expect(fn () => resolve(RequestLoanApproval::class)->handle($draft, $this->treasurer, 'Too early'))->toThrow(InvalidLoan::class, 'while it is draft');
});

it('closes a waiting approval when the loan is withdrawn', function (): void {
    $approval = resolve(RequestLoanApproval::class)->handle($this->loan, $this->treasurer, 'Recommended');
    resolve(CancelLoan::class)->handle($this->loan);

    expect($approval->refresh()->status)->toBe(ApprovalStatus::Rejected)
        ->and($approval->decision_note)->toBe('Withdrawn: the loan was cancelled.')
        ->and(fn () => resolve(DecideLoanApproval::class)->handle($approval, $this->chair, true))->toThrow(ApprovalRefused::class, 'already been decided');
});

it('refuses to decide another kind of approval', function (): void {
    $fine = resolve(ChargeFine::class)->handle($this->borrower, Money::parse('100'), 'Late', CarbonImmutable::parse('2026-04-01'), $this->treasurer);
    $waiver = resolve(RequestFineWaiver::class)->handle($fine, $this->treasurer, 'Was ill');

    expect(fn () => resolve(DecideLoanApproval::class)->handle($waiver, $this->chair, true))->toThrow(InvalidArgumentException::class);
});
