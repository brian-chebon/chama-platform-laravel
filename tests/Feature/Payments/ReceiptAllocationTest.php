<?php

declare(strict_types=1);

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Actions\DecideFineWaiver;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Payments\Actions\DecideReceiptAllocation;
use App\Domain\Payments\Actions\RecordC2bReceipt;
use App\Domain\Payments\Actions\RequestReceiptAllocation;
use App\Domain\Payments\Enums\C2bReceiptStatus;
use App\Domain\Payments\Enums\ReconciliationIssueStatus;
use App\Domain\Payments\Exceptions\ReceiptNotAllocatable;
use App\Domain\Payments\Gateway\C2bPayment;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithPayments;

// Allocating a payment held in 2900 (SPEC §4 and §10): one official proposes the member and schedule, a different one
// approves, and only then does the money move from 2900 to the member's contribution.

uses(InteractsWithPayments::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    $this->actingInGroup($this->group);
    $this->chair = $this->createMember(MembershipRole::Chairperson);
    $this->receipt = heldPayment('TDH1J2K3L4', '1500');
});

/**
 * A paybill payment with an account number nobody has: received, but held in 2900.
 */
function heldPayment(string $transId, string $amount): MpesaC2bReceipt
{
    return resolve(RecordC2bReceipt::class)->handle(new C2bPayment(
        transId: $transId,
        transactionType: 'Pay Bill',
        amount: Money::parse($amount),
        paidAt: CarbonImmutable::parse('2026-04-08 18:42:10', 'Africa/Nairobi'),
        shortcode: '600977',
        billRef: 'BARAKA',
        msisdnMasked: '2547 ***** 002',
        firstName: 'BARAKA',
    ));
}

function askToAllocate(Membership $maker, ?Membership $member = null, ?ContributionSchedule $schedule = null, ?MpesaC2bReceipt $receipt = null): Approval
{
    return resolve(RequestReceiptAllocation::class)->handle(
        $receipt ?? test()->receipt,
        $maker,
        $member ?? test()->member,
        $schedule ?? test()->schedule,
        'Baraka typed his name instead of 0002; confirmed by phone',
    );
}

function decideAllocation(Approval $approval, Membership $checker, bool $approve = true, ?string $note = null): Approval
{
    return resolve(DecideReceiptAllocation::class)->handle($approval, $checker, $approve, $note);
}

function suspense(): Money
{
    return resolve(LedgerService::class)->balance(AccountCode::UnallocatedReceipts);
}

it('holds the payment until a second official approves', function (): void {
    $approval = askToAllocate($this->treasurer);

    expect($approval->status)->toBe(ApprovalStatus::Pending)
        ->and($approval->action)->toBe(ApprovalAction::ReceiptAllocation)
        ->and($approval->details)->toBe(['member_id' => $this->member->id, 'schedule_id' => $this->schedule->id])
        ->and($approval->subject->is($this->receipt))->toBeTrue()
        ->and($this->receipt->refresh()->status)->toBe(C2bReceiptStatus::Unallocated)
        ->and(suspense()->equals(Money::parse('1500')))->toBeTrue();
});

it('moves the money from 2900 to the member\'s contribution on approval, dated the day it arrived', function (): void {
    $approved = decideAllocation(askToAllocate($this->treasurer), $this->chair, note: 'Checked the statement');
    $receipt = $this->receipt->refresh();
    $contribution = $receipt->contribution;
    $lines = $contribution?->journalEntry->lines()->with('account')->get()
        ->mapWithKeys(fn ($line): array => [$line->account->code => [$line->debit_minor, $line->credit_minor, $line->member_id]])->sortKeys()->all();

    expect($approved->status)->toBe(ApprovalStatus::Approved)
        ->and($approved->checker_id)->toBe($this->chair->id)
        ->and($receipt->status)->toBe(C2bReceiptStatus::Allocated)
        ->and($receipt->member_id)->toBe($this->member->id)
        ->and($receipt->allocated_at)->not->toBeNull()
        ->and($contribution?->method)->toBe(PaymentMethod::Mpesa)
        ->and($contribution?->received_on->toDateString())->toBe('2026-04-08')
        ->and($contribution?->recorded_by)->toBe($this->chair->id)
        ->and($contribution?->journalEntry->type)->toBe(EntryType::ReceiptAllocated)
        ->and($lines)->toBe(['2000' => [0, 150_000, $this->member->id], '2900' => [150_000, 0, null]])
        ->and(suspense()->isZero())->toBeTrue()
        ->and(resolve(LedgerService::class)->balance(AccountCode::MpesaPaybill)->equals(Money::parse('1500')))->toBeTrue()
        ->and(resolve(LedgerService::class)->balance(AccountCode::MemberSavings, $this->member)->equals(Money::parse('1500')))->toBeTrue()
        ->and(ReconciliationIssue::query()->sole()->status)->toBe(ReconciliationIssueStatus::Resolved)
        ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
});

it('never lets the official who asked approve it', function (): void {
    $approval = askToAllocate($this->treasurer);

    expect(fn (): Approval => decideAllocation($approval, $this->treasurer))->toThrow(ApprovalRefused::class, 'Another official has to approve this')
        ->and(fn (): Approval => decideAllocation($approval, $this->member))->toThrow(ApprovalRefused::class, 'Only officials')
        ->and($this->receipt->refresh()->status)->toBe(C2bReceiptStatus::Unallocated);
});

it('leaves the payment held after a rejection, and a new request can follow', function (): void {
    decideAllocation(askToAllocate($this->treasurer), $this->chair, approve: false, note: 'Not Baraka: the number is Amani\'s');

    expect($this->receipt->refresh()->status)->toBe(C2bReceiptStatus::Unallocated)
        ->and(suspense()->equals(Money::parse('1500')))->toBeTrue()
        ->and(ReconciliationIssue::query()->sole()->status)->toBe(ReconciliationIssueStatus::Open);

    decideAllocation(askToAllocate($this->treasurer, $this->other), $this->chair);

    expect($this->receipt->refresh()->member_id)->toBe($this->other->id);
});

it('keeps one open request per payment, and refuses one that is not held', function (): void {
    $approval = askToAllocate($this->treasurer);

    expect(fn (): Approval => askToAllocate($this->chair))->toThrow(ApprovalRefused::class, 'already waiting');

    decideAllocation($approval, $this->chair);

    expect(fn (): Approval => askToAllocate($this->treasurer))->toThrow(ReceiptNotAllocatable::class, 'not waiting to be allocated')
        ->and(fn (): Approval => decideAllocation($approval, $this->treasurer))->toThrow(ApprovalRefused::class, 'already been decided');
});

it('needs an active member and an open schedule to ask', function (): void {
    $this->other->update(['status' => MembershipStatus::Suspended]);
    $closed = resolve(CreateSchedule::class)->handle('Building fund', Money::parse('500'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'));
    $closed->update(['active' => false]);

    expect(fn (): Approval => askToAllocate($this->treasurer, $this->other))->toThrow(ReceiptNotAllocatable::class, 'not active')
        ->and(fn (): Approval => askToAllocate($this->treasurer, schedule: $closed))->toThrow(ReceiptNotAllocatable::class, 'is closed');
});

it('refuses on approval if the member left since the request, and changes nothing', function (): void {
    $approval = askToAllocate($this->treasurer);
    $this->member->update(['status' => MembershipStatus::Exited]);

    expect(fn (): Approval => decideAllocation($approval, $this->chair))->toThrow(InvalidContribution::class)
        ->and($approval->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and($this->receipt->refresh()->status)->toBe(C2bReceiptStatus::Unallocated)
        ->and(suspense()->equals(Money::parse('1500')))->toBeTrue();
});

it('keeps each decision to its own kind of approval', function (): void {
    $approval = askToAllocate($this->treasurer);

    expect(fn (): Approval => resolve(DecideFineWaiver::class)->handle($approval, $this->chair, true))
        ->toThrow(InvalidArgumentException::class, 'is not a fine waiver')
        ->and($approval->refresh()->status)->toBe(ApprovalStatus::Pending);
});
