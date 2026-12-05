<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Payments\Actions\ReconcilePayments;
use App\Domain\Payments\Actions\RecordC2bReceipt;
use App\Domain\Payments\Actions\RequestStkPush;
use App\Domain\Payments\Enums\C2bReceiptStatus;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Enums\ReconciliationTrigger;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Gateway\C2bPayment;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\StkOutcome;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Payments\Jobs\ReconcileGroupPayments;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Payments\Models\ReconciliationRun;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;

// The reconciliation page (SPEC §10, §16): officials see what needs deciding, ask for a check, and close issues two
// at a time: one asks on the page, another approves there.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    Bus::fake([QueryStkStatus::class]);
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->chair, $this->treasurer, $this->member, $this->schedule, $this->receipt] = ($this->inGroup)(function (): array {
        $official = fn (MembershipRole $role) => Membership::factory()->role($role)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2026-01-01']);
        $schedule = resolve(CreateSchedule::class)->handle('Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'));

        return [
            $official(MembershipRole::Chairperson),
            $official(MembershipRole::Treasurer),
            Membership::factory()->for(User::factory()->create(['name' => 'Baraka Mfano']))->create(['member_no' => '0007', 'joined_at' => '2026-01-01']),
            $schedule,
            // A till payment: no account number, so it waits in 2900.
            resolve(RecordC2bReceipt::class)->handle(new C2bPayment('TDH1J2K3L4', 'Buy Goods', Money::parse('1500'), CarbonImmutable::now(), '600977', null, '2547 ***** 126', 'BARAKA')),
        ];
    });
    resolve(CurrentGroup::class)->forget();
});

function reconciliationUrl(string $suffix = ''): string
{
    return route('groups.reconciliation.index', test()->group->id).$suffix;
}

it('shows officials the open issues, with the payment behind each', function (): void {
    $this->actingAs($this->treasurer->user)
        ->get(reconciliationUrl())
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('groups/reconciliation')
            ->has('issues', 1)
            ->where('issues.0.type', 'unallocated_receipt')
            ->where('issues.0.payment.reference', 'TDH1J2K3L4')
            ->where('issues.0.payment.amount.formatted', 'KES 1,500.00')
            ->where('issues.0.payment.payer', 'BARAKA 2547 ***** 126')
            ->where('issues.0.approval', null)
            ->where('lastRun', null)
            ->has('members', 3)
            ->has('schedules', 1));
});

it('is for officials only', function (): void {
    $this->actingAs($this->member->user)->get(reconciliationUrl())->assertForbidden();
    $this->actingAs($this->member->user)->post(reconciliationUrl('/runs'))->assertForbidden();
});

it('allocates a payment from the page: one official asks, another approves', function (): void {
    $issue = ($this->inGroup)(fn (): ReconciliationIssue => ReconciliationIssue::query()->sole());

    $this->actingAs($this->treasurer->user)
        ->post(reconciliationUrl("/issues/{$issue->id}/allocation"), [
            'member_id' => $this->member->id,
            'schedule_id' => $this->schedule->id,
            'reason' => 'Baraka called: he paid by till',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(reconciliationUrl());

    $this->actingAs($this->chair->user)
        ->get(reconciliationUrl())
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('issues.0.approval.maker', $this->treasurer->user->name)
            ->where('issues.0.approval.member.member_no', '0007')
            ->where('issues.0.approval.schedule', 'Monthly savings'));

    // The asker can't approve their own request.
    $this->actingAs($this->treasurer->user)
        ->put(reconciliationUrl("/issues/{$issue->id}/allocation"), ['approve' => true])
        ->assertSessionHasErrors('reconciliation');

    $this->actingAs($this->chair->user)
        ->put(reconciliationUrl("/issues/{$issue->id}/allocation"), ['approve' => true])
        ->assertSessionHasNoErrors();

    ($this->inGroup)(function (): void {
        $receipt = MpesaC2bReceipt::query()->sole();
        expect($receipt->status)->toBe(C2bReceiptStatus::Allocated)
            ->and($receipt->contribution?->member_id)->toBe($this->member->id);
    });

    $this->actingAs($this->chair->user)
        ->get(reconciliationUrl())
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('issues', 0)
            ->where('resolved.0.resolution', 'allocated'));
});

it('closes a stuck prompt from the page, and shows a refused rule as a form error', function (): void {
    $request = ($this->inGroup)(function (): MpesaStkRequest {
        $request = resolve(RequestStkPush::class)->handle($this->member, $this->schedule, Money::parse('1000'), PhoneNumber::parse('+254700000007'));
        $gateway = resolve(PaymentGateway::class);
        assert($gateway instanceof FakeGateway);
        $gateway->queryWillSay(StkOutcome::pending((string) $request->checkout_request_id));
        $this->travel(25)->hours();
        resolve(ReconcilePayments::class)->handle(ReconciliationTrigger::Schedule);

        return $request;
    });
    $issue = ($this->inGroup)(fn (): ReconciliationIssue => ReconciliationIssue::query()->where('type', ReconciliationIssueType::StuckPrompt)->sole());
    $url = reconciliationUrl("/issues/{$issue->id}/resolution");

    $this->actingAs($this->treasurer->user)
        ->post($url, ['outcome' => 'paid', 'receipt' => 'NOT-A-RECEIPT', 'paid_on' => '2026-04-10', 'reason' => 'On the statement'])
        ->assertSessionHasErrors(['reconciliation' => 'An M-Pesa receipt is 10 letters and digits, such as SLK4H7RT2B.']);

    $this->actingAs($this->treasurer->user)
        ->post($url, ['outcome' => 'paid', 'receipt' => 'SLK4H7RT2B', 'paid_on' => '2026-04-10', 'reason' => 'On the statement'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->chair->user)
        ->get(reconciliationUrl())
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('issues.1.type', 'stuck_prompt')
            ->where('issues.1.approval.outcome', 'paid')
            ->where('issues.1.approval.receipt', 'SLK4H7RT2B')
            ->where('lastRun.trigger', 'schedule'));

    $this->actingAs($this->chair->user)->put($url, ['approve' => true])->assertSessionHasNoErrors();

    ($this->inGroup)(fn () => expect($request->refresh())
        ->status->toBe(StkStatus::Paid)
        ->mpesa_receipt->toBe('SLK4H7RT2B'));
});

it('queues one check per group when an official asks for it', function (): void {
    Bus::fake([QueryStkStatus::class, ReconcileGroupPayments::class]);

    $this->actingAs($this->treasurer->user)
        ->post(reconciliationUrl('/runs'))
        ->assertRedirect(reconciliationUrl())
        ->assertSessionHasNoErrors();

    Bus::assertDispatched(ReconcileGroupPayments::class, fn (ReconcileGroupPayments $job): bool => $job->groupId === $this->group->id
        && $job->requestedBy === $this->treasurer->id
        && $job->uniqueId() === $this->group->id);
});

it('records who asked when the queued check runs', function (): void {
    app()->call(new ReconcileGroupPayments($this->group->id, $this->treasurer->id)->handle(...));

    $this->actingAs($this->chair->user)
        ->get(reconciliationUrl())
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('lastRun.trigger', 'manual')
            ->where('lastRun.requester', $this->treasurer->user->name)
            ->where('lastRun.ledger.formatted', 'KES 1,500.00')
            ->where('lastRun.records.formatted', 'KES 1,500.00'));

    expect(($this->inGroup)(fn (): int => ReconciliationRun::query()->count()))->toBe(1);
});

it('does not reach another group\'s issues', function (): void {
    $issue = ($this->inGroup)(fn (): ReconciliationIssue => ReconciliationIssue::query()->sole());
    $elsewhere = $this->createGroupWithChart();
    $official = resolve(CurrentGroup::class)->run($elsewhere, fn (): Membership => Membership::factory()->role(MembershipRole::Treasurer)->for(User::factory()->withTwoFactor())->create());

    $this->actingAs($official->user)
        ->post(route('groups.reconciliation.allocation.store', [$elsewhere->id, $issue->id]), [
            'member_id' => $this->member->id,
            'schedule_id' => $this->schedule->id,
            'reason' => 'Not my group',
        ])
        ->assertNotFound();
});
