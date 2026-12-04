<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\MerryGoRound\Enums\SlotStatus;
use App\Domain\MerryGoRound\Models\MgrCycle;
use App\Domain\MerryGoRound\Models\MgrSlot;
use App\Domain\MerryGoRound\Models\MgrSwap;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;

// The merry-go-round page (SPEC §8, §16): starting a cycle, swapping places and paying a round by two officials.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-15 17:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->chair, $this->treasurer, $this->secretary, $this->a, $this->b, $this->pot] = ($this->inGroup)(function (): array {
        $official = fn (MembershipRole $role) => Membership::factory()->role($role)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2025-12-01']);

        return [
            $official(MembershipRole::Chairperson),
            $official(MembershipRole::Treasurer),
            $official(MembershipRole::Secretary),
            Membership::factory()->create(['joined_at' => '2025-12-01']),
            Membership::factory()->create(['joined_at' => '2025-12-01']),
            resolve(CreateSchedule::class)->handle('Merry-go-round', Money::parse('1000'), Frequency::Monthly, 15, CarbonImmutable::parse('2026-01-01'), AccountCode::MerryGoRoundPot),
        ];
    });
    resolve(CurrentGroup::class)->forget();
});

it('runs a cycle from the page: start, swap, then a round paid by two officials', function (): void {
    $this->actingAs($this->treasurer->user)
        ->post(route('groups.merry-go-round.store', $this->group->id), [
            'schedule_id' => $this->pot->id,
            'name' => '2026',
            'order_method' => 'fixed',
            'first_payout' => '2026-01-01',
            'members' => [$this->a->id, $this->b->id],
        ])
        ->assertSessionHasNoErrors();

    [$first, $second] = ($this->inGroup)(fn (): array => MgrCycle::query()->sole()->slots()->get()->all());

    // A offers to swap; B agrees; the secretary confirms.
    $this->actingAs($this->a->user)->post(route('groups.merry-go-round.swaps.store', $this->group->id), ['from_slot_id' => $first->id, 'to_slot_id' => $second->id])->assertSessionHasNoErrors();
    $swap = ($this->inGroup)(fn (): MgrSwap => MgrSwap::query()->sole());
    $this->actingAs($this->b->user)->put(route('groups.merry-go-round.swaps.update', ['group' => $this->group->id, 'swap' => $swap->id]), ['step' => 'accept'])->assertSessionHasNoErrors();
    $this->actingAs($this->secretary->user)->put(route('groups.merry-go-round.swaps.update', ['group' => $this->group->id, 'swap' => $swap->id]), ['step' => 'confirm'])->assertSessionHasNoErrors();

    $round1 = ($this->inGroup)(fn (): MgrSlot => MgrSlot::query()->where('position', 1)->sole());

    expect($round1->member_id)->toBe($this->b->id)->and($round1->payout_on->toDateString())->toBe('2026-01-15');

    ($this->inGroup)(function (): void {
        foreach ([$this->a, $this->b] as $member) {
            resolve(RecordContribution::class)->handle($member, $this->pot, Money::parse('1000'), PaymentMethod::Cash, CarbonImmutable::parse('2026-01-15', 'Africa/Nairobi'), $this->treasurer);
        }
    });

    $this->actingAs($this->treasurer->user)
        ->get(route('groups.merry-go-round.index', $this->group->id))
        ->assertInertia(fn (Assert $page): AssertableInertia => $page->component('groups/merry-go-round')->has('cycles', 1)->where('me.canStart', true));

    $this->post(route('groups.merry-go-round.payout.store', ['group' => $this->group->id, 'slot' => $round1->id]), ['reason' => 'Round 1'])->assertSessionHasNoErrors();
    $this->put(route('groups.merry-go-round.payout.update', ['group' => $this->group->id, 'slot' => $round1->id]), ['approve' => '1', 'method' => 'cash', 'paid_on' => '2026-01-15'])
        ->assertSessionHasErrors('mgr');

    $this->actingAs($this->chair->user)
        ->put(route('groups.merry-go-round.payout.update', ['group' => $this->group->id, 'slot' => $round1->id]), ['approve' => '1', 'method' => 'mpesa', 'paid_on' => '2026-01-15'])
        ->assertSessionHasNoErrors();

    expect(($this->inGroup)(fn (): SlotStatus => MgrSlot::query()->whereKey($round1->id)->sole()->status))->toBe(SlotStatus::PaidOut);
});

it('shows every member the order, but only lets the chair or treasurer start one', function (): void {
    $this->actingAs($this->a->user)
        ->get(route('groups.merry-go-round.index', $this->group->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page): AssertableInertia => $page->where('me.canStart', false)->where('me.official', false));

    $this->post(route('groups.merry-go-round.store', $this->group->id), [
        'schedule_id' => $this->pot->id, 'name' => 'Mine', 'order_method' => 'fixed', 'first_payout' => '2026-01-01',
        'members' => [$this->a->id, $this->b->id],
    ])->assertSessionHasErrors(['mgr' => 'Only the chairperson or the treasurer starts a merry-go-round.']);
});
