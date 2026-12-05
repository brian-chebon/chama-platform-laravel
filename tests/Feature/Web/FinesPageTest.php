<?php

declare(strict_types=1);

use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;

// The fines page (SPEC §6, §16).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);
    [$this->chair, $this->treasurer, $this->member] = ($this->inGroup)(function (): array {
        $official = fn (MembershipRole $role) => Membership::factory()->role($role)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2026-01-01']);

        return [$official(MembershipRole::Chairperson), $official(MembershipRole::Treasurer), Membership::factory()->for(User::factory())->create(['joined_at' => '2026-01-01'])];
    });
    $this->fine = ($this->inGroup)(fn (): Fine => resolve(ChargeFine::class)->handle($this->member, Money::parse('500'), 'Late to the meeting', CarbonImmutable::parse('2026-04-05'), $this->chair));
    resolve(CurrentGroup::class)->forget();
    $this->page = route('groups.fines.index', $this->group->id);
});

it('shows a member what they owe, and an official everything still owed', function (): void {
    $this->actingAs($this->member->user)->get($this->page)->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('groups/fines')
            ->where('myOutstanding.formatted', 'KES 500.00')
            ->has('fines', 1)
            ->where('can.seeAll', false)
            ->where('can.pay', false));

    $this->actingAs($this->treasurer->user)->get($this->page)
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('can', ['seeAll' => true, 'charge' => true, 'pay' => true, 'manageRules' => true])
            ->has('members', 3));
});

it('records a payment once for a double submit, then the fine is paid', function (): void {
    $form = ['amount' => '500', 'method' => 'cash', 'received_on' => '2026-04-10', 'idempotency_key' => str_repeat('a', 26)];

    $this->actingAs($this->treasurer->user)->post(route('groups.fines.payments.store', [$this->group->id, $this->fine->id]), $form)->assertSessionHasNoErrors();
    $this->post(route('groups.fines.payments.store', [$this->group->id, $this->fine->id]), $form)->assertSessionHasNoErrors();

    expect(($this->inGroup)(fn (): FineStatus => $this->fine->refresh()->status))->toBe(FineStatus::Paid);
});

it('charges a fine, waives one with two officials, and switches a rule off', function (): void {
    $this->actingAs($this->chair->user)
        ->post(route('groups.fines.store', $this->group->id), ['member_id' => $this->member->id, 'amount' => '100', 'reason' => 'Phone rang'])
        ->assertSessionHasNoErrors();
    $this->post(route('groups.fines.waiver.store', [$this->group->id, $this->fine->id]), ['reason' => 'Bus broke down'])->assertSessionHasNoErrors();
    $this->put(route('groups.fines.waiver.update', [$this->group->id, $this->fine->id]), ['approve' => true])->assertSessionHasErrors('fines');
    $this->actingAs($this->treasurer->user)->put(route('groups.fines.waiver.update', [$this->group->id, $this->fine->id]), ['approve' => true])->assertSessionHasNoErrors();

    $this->post(route('groups.fine-rules.store', $this->group->id), ['name' => 'Late savings', 'type' => 'absence', 'amount' => '200'])->assertSessionHasNoErrors();
    $rule = ($this->inGroup)(fn (): FineRule => FineRule::query()->sole());
    $this->put(route('groups.fine-rules.update', [$this->group->id, $rule->id]), ['active' => false])->assertSessionHasNoErrors();

    ($this->inGroup)(function (): void {
        expect($this->fine->refresh()->status)->toBe(FineStatus::Waived)
            ->and(Fine::query()->count())->toBe(2)
            ->and(FineRule::query()->sole()->active)->toBeFalse();
    });
});

it('keeps members away from the officials\' steps', function (): void {
    $this->actingAs($this->member->user)
        ->post(route('groups.fines.payments.store', [$this->group->id, $this->fine->id]), ['amount' => '1', 'method' => 'cash', 'received_on' => '2026-04-10', 'idempotency_key' => str_repeat('b', 26)])
        ->assertForbidden();
    $this->post(route('groups.fines.store', $this->group->id), ['member_id' => $this->member->id, 'amount' => '1', 'reason' => 'x'])->assertForbidden();
});
