<?php

declare(strict_types=1);

use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Actions\RequestFineWaiver;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Actions\RequestLoanApproval;
use App\Domain\Reports\GroupDashboard;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

// The officials' overview and the approvals inbox (SPEC §16, Dashboard v2).

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-02 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->chair, $this->treasurer, $this->amani, $this->baraka, $this->schedule] = ($this->inGroup)(function (): array {
        // Officials who joined after the last due date owe nothing, so the arrears are the two members'.
        $official = fn (MembershipRole $role) => Membership::factory()->role($role)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2026-04-06']);

        return [
            $official(MembershipRole::Chairperson),
            $official(MembershipRole::Treasurer),
            Membership::factory()->for(User::factory()->create(['name' => 'Amani Otieno']))->create(['member_no' => '0003', 'joined_at' => '2026-01-01']),
            Membership::factory()->for(User::factory()->create(['name' => 'Baraka Wanjiru']))->create(['member_no' => '0004', 'joined_at' => '2026-01-01']),
            resolve(CreateSchedule::class)->handle('Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01')),
        ];
    });
    $record = fn (Membership $member, string $amount, PaymentMethod $method, string $on): mixed => ($this->inGroup)(
        fn () => resolve(RecordContribution::class)->handle($member, $this->schedule, Money::parse($amount), $method, CarbonImmutable::parse($on, 'Africa/Nairobi'), $this->treasurer),
    );

    $this->travelTo(CarbonImmutable::parse('2026-01-15 12:00', 'Africa/Nairobi'));
    $record($this->amani, '1000', PaymentMethod::Cash, '2026-01-15');

    // Amani saves enough by February to borrow KES 6,000 (3× savings), paid out in cash on 5 February.
    $this->travelTo(CarbonImmutable::parse('2026-02-05 12:00', 'Africa/Nairobi'));
    $record($this->amani, '3000', PaymentMethod::Mpesa, '2026-02-03');
    ($this->inGroup)(fn () => $this->activeLoan(
        $this->loanProduct(['guarantors_required' => 0, 'min_membership_months' => 0]),
        $this->amani, 600_000, [], $this->chair, $this->treasurer, $this->treasurer, '2026-02-05',
    ));

    $this->travelTo(CarbonImmutable::parse('2026-03-01 12:00', 'Africa/Nairobi'));
    $record($this->baraka, '1000', PaymentMethod::Cash, '2026-03-01');

    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    ($this->inGroup)(fn () => resolve(GeneratePeriods::class)->handle(ContributionSchedule::query()->sole(), CarbonImmutable::now()));
    resolve(CurrentGroup::class)->forget();
});

it('adds up twelve months of collections and month-end cash from the books', function (): void {
    $dashboard = ($this->inGroup)(fn (): array => resolve(GroupDashboard::class)->build());
    $months = collect($dashboard['months'])->keyBy('month');

    expect($dashboard['months'])->toHaveCount(12)
        ->and($dashboard['months'][0]['month'])->toBe('2025-05')
        ->and($dashboard['months'][11]['month'])->toBe('2026-04')
        ->and($months['2026-01']['cash']->minor)->toBe(100_000)
        ->and($months['2026-02']['mpesa']->minor)->toBe(300_000)
        ->and($months['2026-03']['collected']->minor)->toBe(100_000)
        ->and($months['2026-04']['collected']->minor)->toBe(0)
        // Month-end cash runs on: January's 1,000 is still there at the end of every later month, less the loan.
        ->and($months['2026-01']['cash_at_end']->minor)->toBe(100_000)
        ->and($months['2026-04']['cash_at_end']->minor)->toBe($dashboard['cash']['total']->minor)
        ->and($dashboard['cash']['total']->minor)->toBe($dashboard['cash']['mpesa']->minor + $dashboard['cash']['cash']->minor)
        ->and($dashboard['cash']['mpesa']->minor)->toBe(300_000);
});

it('lists the members behind, most behind first, and the loan book by days late', function (): void {
    $dashboard = ($this->inGroup)(fn (): array => resolve(GroupDashboard::class)->build());

    // Four months due (5 Jan to 5 Apr) at 1,000: Amani paid 4,000, Baraka 1,000.
    expect($dashboard['arrears']['members_behind'])->toBe(1)
        ->and($dashboard['arrears']['total']->minor)->toBe(300_000)
        ->and($dashboard['arrears']['members'][0]['name'])->toBe('Baraka Wanjiru')
        ->and($dashboard['arrears']['members'][0]['member_no'])->toBe('0004');

    // The first installment (5 March) is 36 days late and unpaid: the whole loan is in 31-60 days and at risk.
    $aging = collect($dashboard['loan_book']['aging'])->keyBy('key');

    expect($dashboard['loan_book']['loans'])->toBe(1)
        ->and($dashboard['loan_book']['par30_bp'])->toBe(10_000)
        ->and($aging['31_60']['loans'])->toBe(1)
        ->and($aging['31_60']['principal']->minor)->toBe(600_000)
        ->and($aging['current']['loans'])->toBe(0)
        ->and($dashboard['loan_book']['by_status'])->toBe(['active' => 1]);
});

it('shows the overview to officials only', function (): void {
    $this->actingAs($this->treasurer->user)->get(route('groups.overview', $this->group->id))->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('groups/overview')
            ->where('as_of', '2026-04-10')
            ->has('months', 12)
            ->where('arrears.total.formatted', 'KES 3,000.00')
            ->where('loan_book.outstanding.formatted', 'KES 6,000.00'));

    $this->actingAs($this->amani->user)->get(route('groups.overview', $this->group->id))->assertForbidden();
});

it('lists the requests waiting for a second official, split by who asked', function (): void {
    ($this->inGroup)(function (): void {
        $fine = resolve(ChargeFine::class)->handle($this->baraka, Money::parse('200'), 'Late to the meeting', CarbonImmutable::parse('2026-04-01'), $this->chair);
        resolve(RequestFineWaiver::class)->handle($fine, $this->chair, 'Bus broke down');
        $loan = $this->submittedLoan($this->loanProduct(['name' => 'Emergency', 'guarantors_required' => 0, 'min_membership_months' => 0]), $this->baraka, 100_000);
        resolve(RequestLoanApproval::class)->handle($loan, $this->treasurer, 'Small and covered by savings');
    });

    $this->actingAs($this->treasurer->user)->get(route('groups.approvals.index', $this->group->id))->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('groups/approvals')
            ->has('to_decide', 1)
            ->where('to_decide.0.action', 'fine_waiver')
            ->where('to_decide.0.member', 'Baraka Wanjiru')
            ->where('to_decide.0.amount.formatted', 'KES 200.00')
            ->where('to_decide.0.reason', 'Bus broke down')
            ->where('to_decide.0.mine', false)
            ->has('waiting_on_others', 1)
            ->where('waiting_on_others.0.action', 'loan_approval')
            ->where('waiting_on_others.0.amount.formatted', 'KES 1,000.00')
            ->where('waiting_on_others.0.mine', true));

    expect(($this->inGroup)(fn (): int => Approval::query()->count()))->toBe(3);

    $this->actingAs($this->amani->user)->get(route('groups.approvals.index', $this->group->id))->assertForbidden();
});
