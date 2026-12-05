<?php

declare(strict_types=1);

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Payments\Actions\DecideIssueResolution;
use App\Domain\Payments\Actions\DecideReceiptAllocation;
use App\Domain\Payments\Actions\ReconcilePayments;
use App\Domain\Payments\Actions\RecordC2bReceipt;
use App\Domain\Payments\Actions\RequestIssueResolution;
use App\Domain\Payments\Actions\RequestReceiptAllocation;
use App\Domain\Payments\Actions\RequestStkPush;
use App\Domain\Payments\Enums\IssueOutcome;
use App\Domain\Payments\Enums\ReconciliationIssueStatus;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Enums\ReconciliationTrigger;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Exceptions\IssueNotResolvable;
use App\Domain\Payments\Gateway\C2bPayment;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Gateway\StkOutcome;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Payments\Models\ReconciliationRun;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Bus;
use Tests\Concerns\InteractsWithPayments;

// Reconciliation (SPEC §10, ADR 0011): M-Pesa against the books, nightly and on demand. It re-asks Safaricom about
// prompts nobody settled, raises issues for what officials must decide, closes the ones whose cause is gone, and
// compares 2900 with the payments waiting there. Closing an issue takes two officials.

uses(InteractsWithPayments::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    $this->actingInGroup($this->group);
    $this->chair = $this->createMember(MembershipRole::Chairperson);
    Bus::fake([QueryStkStatus::class]);
});

function prompt(string $amount = '1000', ?Membership $member = null): MpesaStkRequest
{
    return resolve(RequestStkPush::class)->handle($member ?? test()->member, test()->schedule, Money::parse($amount), PhoneNumber::parse('+254700000002'));
}

function reconcile(): ReconciliationRun
{
    return resolve(ReconcilePayments::class)->handle(ReconciliationTrigger::Schedule);
}

/**
 * @return list<string> the open issues' kinds, sorted
 */
function openIssues(): array
{
    return ReconciliationIssue::query()->where('status', ReconciliationIssueStatus::Open)->get()
        ->map(fn (ReconciliationIssue $i): string => $i->type->value)->sort()->values()->all();
}

function issueOf(ReconciliationIssueType $type): ReconciliationIssue
{
    return ReconciliationIssue::query()->where('type', $type)->sole();
}

function callback(MpesaStkRequest $request, string $amount, ?string $receipt): void
{
    test()->postCallback(FakeGateway::paidCallback((string) $request->checkout_request_id, Money::parse($amount), $receipt))->assertOk();
}

function resolveIssue(ReconciliationIssue $issue, IssueOutcome $outcome, ?string $receipt = null, ?string $paidOn = null): Approval
{
    return resolve(RequestIssueResolution::class)->handle(
        $issue,
        test()->treasurer,
        $outcome,
        'Checked the paybill statement',
        $receipt,
        $paidOn === null ? null : CarbonImmutable::parse($paidOn, 'Africa/Nairobi'),
    );
}

function suspenseBalance(): Money
{
    return resolve(LedgerService::class)->balance(AccountCode::UnallocatedReceipts);
}

describe('asking Safaricom again', function (): void {
    it('settles prompts still pending ten minutes on, and flags the receipt a status query cannot give', function (): void {
        $request = prompt();
        $this->travel(11)->minutes();

        $run = reconcile();

        expect($run->requeried)->toBe(1)
            ->and($run->settled)->toBe(1)
            ->and($run->issues_opened)->toBe(1)
            ->and($run->finished_at)->not->toBeNull()
            ->and($request->refresh()->status)->toBe(StkStatus::Paid)
            ->and($request->queries)->toBe(1)
            ->and(Contribution::query()->count())->toBe(1)
            ->and(openIssues())->toBe(['missing_receipt']);
    });

    it('leaves a prompt alone while the person may still be typing their PIN', function (): void {
        $request = prompt();
        $this->travel(5)->minutes();

        expect(reconcile()->requeried)->toBe(0)
            ->and($request->refresh()->status)->toBe(StkStatus::Pending);
    });

    it('counts Safaricom being unreachable and tries again on the next run', function (): void {
        $request = prompt();
        $this->travel(11)->minutes();
        $this->gateway()->breakDown();

        $run = reconcile();

        expect($run->unreachable)->toBe(1)
            ->and($run->requeried)->toBe(0)
            ->and($request->refresh()->status)->toBe(StkStatus::Pending);
    });

    it('raises a stuck prompt after a day, and closes it once M-Pesa settles the prompt', function (): void {
        $request = prompt();
        $this->gateway()->queryWillSay(StkOutcome::pending((string) $request->checkout_request_id, 'The transaction is being processed'));
        $this->travel(25)->hours();

        expect(reconcile()->issues_opened)->toBe(1)
            ->and(openIssues())->toBe(['stuck_prompt']);

        callback($request, '1000', 'TDA1B2C3D4');
        $run = reconcile();

        expect($run->issues_closed)->toBe(1)
            ->and(openIssues())->toBe([])
            ->and(issueOf(ReconciliationIssueType::StuckPrompt)->resolution)->toBe('settled by M-Pesa');
    });
});

describe('issues raised as payments settle', function (): void {
    it('fills the receipt from a callback that comes after the status query, and closes the issue', function (): void {
        $request = prompt();
        $this->travel(11)->minutes();
        reconcile();

        callback($request, '1000', 'TDA1B2C3D4');

        expect($request->refresh()->mpesa_receipt)->toBe('TDA1B2C3D4')
            ->and(Contribution::query()->count())->toBe(1)
            ->and(openIssues())->toBe([])
            ->and(issueOf(ReconciliationIssueType::MissingReceipt)->resolution)->toBe('receipt from a late callback');
    });

    it('flags an amount other than the one asked for, which stays open until explained', function (): void {
        $request = prompt('1000');

        callback($request, '900', 'TDA1B2C3D4');
        reconcile();

        expect(openIssues())->toBe(['amount_mismatch'])
            ->and($request->refresh()->paid_amount_minor?->minor)->toBe(90_000);
    });

    it('lists a prompt paid into 2900, and two officials allocate it like a paybill payment', function (): void {
        $request = prompt();
        $this->member->forceFill(['status' => MembershipStatus::Exited])->save();
        callback($request, '1000', 'TDA1B2C3D4');

        expect(openIssues())->toBe(['unmatched_prompt'])
            ->and(suspenseBalance()->equals(Money::parse('1000')))->toBeTrue();

        $approval = resolve(RequestReceiptAllocation::class)->handle($request->refresh(), $this->treasurer, $this->other, $this->schedule, 'Baraka asked for it to count for his wife Amani');
        resolve(DecideReceiptAllocation::class)->handle($approval, $this->chair, true);

        $request->refresh();
        expect($request->contribution?->member_id)->toBe($this->other->id)
            ->and($request->allocated_at)->not->toBeNull()
            ->and($request->isUnallocated())->toBeFalse()
            ->and(suspenseBalance()->isZero())->toBeTrue()
            ->and(openIssues())->toBe([])
            ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
    });

    it('raises a missed issue for a payment already waiting in 2900, and raises nothing twice', function (): void {
        $receipt = resolve(RecordC2bReceipt::class)->handle(new C2bPayment(
            transId: 'TDH1J2K3L4',
            transactionType: 'Pay Bill',
            amount: Money::parse('1500'),
            paidAt: CarbonImmutable::parse('2026-04-08 18:42:10', 'Africa/Nairobi'),
            shortcode: '600977',
            billRef: 'BARAKA',
            msisdnMasked: '2547 ***** 002',
            firstName: 'BARAKA',
        ));
        ReconciliationIssue::query()->delete();

        expect(reconcile()->issues_opened)->toBe(1)
            ->and(reconcile()->issues_opened)->toBe(0)
            ->and(issueOf(ReconciliationIssueType::UnallocatedReceipt)->subject_id)->toBe($receipt->id);
    });
});

describe('2900 against the payments waiting there', function (): void {
    it('agrees when every shilling in 2900 is a payment waiting to be allocated', function (): void {
        resolve(RecordC2bReceipt::class)->handle(new C2bPayment('TDH1J2K3L4', 'Buy Goods', Money::parse('1500'), CarbonImmutable::now(), '600977', null, null, null));

        $run = reconcile();

        expect($run->suspense_ledger_minor->minor)->toBe(150_000)
            ->and($run->suspense_records_minor->minor)->toBe(150_000)
            ->and(openIssues())->toBe(['unallocated_receipt']);
    });

    it('raises one issue for a difference, replaces it when the difference changes, and closes it when they agree', function (): void {
        $move = fn (string $amount, string $key) => resolve(LedgerService::class)->post(new EntryData(
            type: EntryType::ReceiptAllocated,
            description: 'Moved out of 2900 by hand',
            lines: [
                LineData::debit(AccountCode::UnallocatedReceipts, Money::parse($amount)),
                LineData::credit(AccountCode::MemberSavings, Money::parse($amount), $this->member),
            ],
            idempotencyKey: $key,
        ));
        $move('300', 'by-hand-1');

        $first = reconcile();
        $again = reconcile();

        expect($first->issues_opened)->toBe(1)
            ->and($first->suspenseDifference()->minor)->toBe(-30_000)
            ->and($again->issues_opened)->toBe(0)
            ->and(openIssues())->toBe(['suspense_mismatch']);

        $move('200', 'by-hand-2');
        $changed = reconcile();

        expect($changed->issues_opened)->toBe(1)
            ->and($changed->issues_closed)->toBe(1)
            ->and(ReconciliationIssue::query()->where('status', ReconciliationIssueStatus::Open)->sole()->subject_id)->toBe($changed->id);

        resolve(LedgerService::class)->post(new EntryData(
            type: EntryType::Reversal,
            description: 'Put back',
            lines: [
                LineData::debit(AccountCode::MemberSavings, Money::parse('500'), $this->member),
                LineData::credit(AccountCode::UnallocatedReceipts, Money::parse('500')),
            ],
            idempotencyKey: 'put-back',
        ));

        expect(reconcile()->issues_closed)->toBe(1)
            ->and(openIssues())->toBe([]);
    });
});

describe('closing an issue takes two officials', function (): void {
    beforeEach(function (): void {
        $this->request = prompt();
        $this->gateway()->queryWillSay(StkOutcome::pending((string) $this->request->checkout_request_id, 'The transaction is being processed'));
        $this->travel(25)->hours();
        reconcile();
        $this->stuck = issueOf(ReconciliationIssueType::StuckPrompt);
    });

    it('settles a stuck prompt as paid with the receipt from the statement, counting the money', function (): void {
        $approval = resolveIssue($this->stuck, IssueOutcome::Paid, ' slk4h7rt2b ', '2026-04-10');

        expect($approval->action)->toBe(ApprovalAction::IssueResolution)
            ->and($approval->details)->toBe(['outcome' => 'paid', 'receipt' => 'SLK4H7RT2B', 'paid_on' => '2026-04-10'])
            ->and($this->request->refresh()->status)->toBe(StkStatus::Pending);

        resolve(DecideIssueResolution::class)->handle($approval, $this->chair, true);

        $request = $this->request->refresh();
        expect($request->status)->toBe(StkStatus::Paid)
            ->and($request->mpesa_receipt)->toBe('SLK4H7RT2B')
            ->and($request->contribution?->received_on->toDateString())->toBe('2026-04-10')
            ->and($this->stuck->refresh()->status)->toBe(ReconciliationIssueStatus::Resolved)
            ->and($this->stuck->resolution)->toBe('paid: SLK4H7RT2B')
            ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
    });

    it('marks a stuck prompt not paid', function (): void {
        resolve(DecideIssueResolution::class)->handle(resolveIssue($this->stuck, IssueOutcome::NotPaid), $this->chair, true);

        expect($this->request->refresh()->status)->toBe(StkStatus::Failed)
            ->and($this->request->result_desc)->toBe('Not paid, confirmed by two officials.')
            ->and(Contribution::query()->count())->toBe(0)
            ->and($this->stuck->refresh()->resolution)->toBe('not_paid');
    });

    it('changes nothing on a rejection, and never lets the asker approve', function (): void {
        $approval = resolveIssue($this->stuck, IssueOutcome::NotPaid);

        expect(fn () => resolve(DecideIssueResolution::class)->handle($approval, $this->treasurer, true))->toThrow(ApprovalRefused::class);

        $rejected = resolve(DecideIssueResolution::class)->handle($approval, $this->chair, false, 'The statement shows it');

        expect($rejected->status)->toBe(ApprovalStatus::Rejected)
            ->and($this->request->refresh()->status)->toBe(StkStatus::Pending)
            ->and($this->stuck->refresh()->isOpen())->toBeTrue();
    });

    it('refuses a receipt that is malformed or already on another payment', function (): void {
        resolve(RecordC2bReceipt::class)->handle(new C2bPayment('TDH1J2K3L4', 'Buy Goods', Money::parse('50'), CarbonImmutable::now(), '600977', null, null, null));

        expect(fn (): Approval => resolveIssue($this->stuck, IssueOutcome::Paid, 'TDH1', '2026-04-10'))->toThrow(IssueNotResolvable::class, 'An M-Pesa receipt is 10 letters')
            ->and(fn (): Approval => resolveIssue($this->stuck, IssueOutcome::Paid, 'TDH1J2K3L4', '2026-04-10'))->toThrow(IssueNotResolvable::class, 'already on another payment')
            ->and(fn (): Approval => resolveIssue($this->stuck, IssueOutcome::Paid, 'SLK4H7RT2B', '2026-04-01'))->toThrow(IssueNotResolvable::class, 'between the day of the prompt and today')
            ->and(fn (): Approval => resolveIssue($this->stuck, IssueOutcome::Acknowledge))->toThrow(IssueNotResolvable::class, 'not a way to close');
    });

    it('decides nothing when M-Pesa settled the prompt after the request', function (): void {
        $approval = resolveIssue($this->stuck, IssueOutcome::NotPaid);
        callback($this->request, '1000', 'TDA1B2C3D4');

        expect(fn () => resolve(DecideIssueResolution::class)->handle($approval, $this->chair, true))
            ->toThrow(IssueNotResolvable::class, 'nothing is left to decide');

        expect($approval->refresh()->isPending())->toBeTrue()
            ->and($this->request->refresh()->status)->toBe(StkStatus::Paid);
    });

    it('adds a missing receipt, and explains a difference in amount', function (): void {
        $paid = prompt('1000');
        $short = prompt('1000', $this->other);
        callback($short, '900', 'TDB1B2C3D4');
        $this->travel(11)->minutes();
        reconcile();

        resolve(DecideIssueResolution::class)->handle(resolveIssue(issueOf(ReconciliationIssueType::MissingReceipt), IssueOutcome::Receipt, 'SLK4H7RT2B'), $this->chair, true);
        resolve(DecideIssueResolution::class)->handle(resolveIssue(issueOf(ReconciliationIssueType::AmountMismatch), IssueOutcome::Acknowledge), $this->chair, true);

        expect($paid->refresh()->mpesa_receipt)->toBe('SLK4H7RT2B')
            ->and(issueOf(ReconciliationIssueType::AmountMismatch)->resolution)->toBe('acknowledge')
            ->and(openIssues())->toBe(['stuck_prompt']);
    });

    it('closes money in 2900 only by allocating it', function (): void {
        resolve(RecordC2bReceipt::class)->handle(new C2bPayment('TDH1J2K3L4', 'Buy Goods', Money::parse('50'), CarbonImmutable::now(), '600977', null, null, null));

        expect(fn (): Approval => resolveIssue(issueOf(ReconciliationIssueType::UnallocatedReceipt), IssueOutcome::Acknowledge))
            ->toThrow(IssueNotResolvable::class, 'allocating it to a member');
    });
});

it('runs every group from the command, scheduled nightly at 02:00 EAT', function (): void {
    prompt();
    $this->travel(11)->minutes();

    $this->artisan('payments:reconcile')
        ->expectsOutputToContain('Reconciled 1 group(s): 1 prompt(s) asked about again, 1 settled')
        ->assertSuccessful();

    $event = collect(resolve(Schedule::class)->events())->first(fn (Event $e): bool => str_contains((string) $e->command, 'payments:reconcile'));

    expect(MpesaStkRequest::query()->sole()->status)->toBe(StkStatus::Paid)
        ->and(ReconciliationRun::query()->sole()->trigger)->toBe(ReconciliationTrigger::Schedule)
        ->and($event?->expression)->toBe('0 2 * * *')
        ->and($event?->timezone)->toBe('Africa/Nairobi');
});

it('keeps each group\'s payments to itself', function (): void {
    $request = prompt();
    $this->travel(11)->minutes();

    $this->actingInGroup($this->createGroupWithChart());
    $run = reconcile();

    expect($run->requeried)->toBe(0)
        ->and(MpesaStkRequest::query()->count())->toBe(0);

    $this->actingInGroup($this->group);
    expect($request->refresh()->status)->toBe(StkStatus::Pending);
});
