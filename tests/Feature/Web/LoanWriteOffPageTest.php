<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

// Defaulting and writing off a loan through the loan page (SPEC §7, §16), and the request in the approvals inbox.

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-05 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->chair, $this->treasurer, $this->borrower, $this->guarantor, $this->loan] = ($this->inGroup)(function (): array {
        $official = fn (MembershipRole $role) => Membership::factory()->role($role)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2025-12-01']);
        [$chair, $treasurer] = [$official(MembershipRole::Chairperson), $official(MembershipRole::Treasurer)];
        $borrower = Membership::factory()->create(['joined_at' => '2025-12-01']);
        $guarantor = Membership::factory()->create(['joined_at' => '2025-12-01']);
        $this->saveFor($borrower, 2_000_000);
        $this->saveFor($guarantor, 3_000_000);
        $loan = $this->activeLoan($this->loanProduct(['min_membership_months' => 0]), $borrower, 3_000_000, [[$guarantor, 1_000_000]], $chair, $treasurer, $treasurer, '2026-01-05');

        return [$chair, $treasurer, $borrower, $guarantor, $loan];
    });

    // Nothing paid: the first installment (5 February) is 94 days late.
    $this->travelTo(CarbonImmutable::parse('2026-05-10 09:00', 'Africa/Nairobi'));
    resolve(CurrentGroup::class)->forget();
    $this->args = ['group' => $this->group->id, 'loan' => $this->loan->id];
});

it('marks the loan defaulted, then one official asks and another writes it off', function (): void {
    $this->actingAs($this->chair->user)->get(route('groups.loans.show', $this->args))
        ->assertInertia(fn (Assert $page): Assert => $page->where('can.mark_defaulted', true)->where('days_late', 94));

    $this->actingAs($this->chair->user)->post(route('groups.loans.default', $this->args))
        ->assertRedirect(route('groups.loans.show', $this->args));
    $this->actingAs($this->chair->user)->post(route('groups.loans.write-off.store', $this->args), ['reason' => 'Moved away, no answer', 'from_guarantors' => '1'])
        ->assertRedirect(route('groups.loans.show', $this->args));

    $this->actingAs($this->treasurer->user)->get(route('groups.loans.show', $this->args))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('loan.status', 'defaulted')
            ->where('can.decide_write_off', true)
            ->where('can.request_write_off', false)
            ->where('write_off.reason', 'Moved away, no answer')
            ->where('write_off.from_guarantors', true));
    $this->actingAs($this->treasurer->user)->get(route('groups.approvals.index', $this->group->id))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('to_decide.0.action', 'loan_write_off')
            ->where('to_decide.0.amount.formatted', 'KES 30,000.00'));

    $this->actingAs($this->treasurer->user)->post(route('groups.loans.write-off.decision', $this->args), ['approve' => '1'])
        ->assertRedirect(route('groups.loans.show', $this->args));

    expect(($this->inGroup)(fn (): LoanStatus => Loan::query()->findOrFail($this->loan->id)->status))->toBe(LoanStatus::WrittenOff);
});

it('keeps the steps from members, the borrower and guarantors included', function (): void {
    $this->actingAs($this->borrower->user)->post(route('groups.loans.default', $this->args))->assertForbidden();
    $this->actingAs($this->guarantor->user)->post(route('groups.loans.write-off.store', $this->args), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($this->guarantor->user)->get(route('groups.loans.show', $this->args))
        ->assertInertia(fn (Assert $page): Assert => $page->where('can.mark_defaulted', false));
});
