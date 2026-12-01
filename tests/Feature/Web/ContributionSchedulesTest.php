<?php

declare(strict_types=1);

use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Models\ContributionPeriod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;

// Setting up contribution schedules from the web (SPEC §6), so a new group can get to "record cash".

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->chair, $this->treasurer, $this->secretary, $this->member] = ($this->inGroup)(fn (): array => [
        Membership::factory()->role(MembershipRole::Chairperson)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2026-01-01']),
        Membership::factory()->role(MembershipRole::Treasurer)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2026-01-01']),
        Membership::factory()->role(MembershipRole::Secretary)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2026-01-01']),
        Membership::factory()->create(['joined_at' => '2026-01-01']),
    ]);

    resolve(CurrentGroup::class)->forget();

    $this->form = [
        'name' => 'Monthly savings',
        'amount' => '1,000',
        'frequency' => 'monthly',
        'due_day' => '5',
        'starts_on' => '2026-01-01',
        'purpose' => 'savings',
    ];
});

it('lets the chairperson set up a schedule, with its periods up to today', function (): void {
    $this->actingAs($this->chair->user)
        ->post(route('groups.schedules.store', $this->group->id), $this->form)
        ->assertSessionHasNoErrors();

    ($this->inGroup)(function (): void {
        $schedule = ContributionSchedule::query()->sole();

        expect($schedule->name)->toBe('Monthly savings')
            ->and($schedule->amount_minor->minor)->toBe(100_000)
            ->and($schedule->frequency)->toBe(Frequency::Monthly)
            ->and($schedule->account_code)->toBe('2000')
            ->and(ContributionPeriod::query()->where('schedule_id', $schedule->id)->count())->toBe(4);
    });

    $this->actingAs($this->member->user)
        ->get(route('groups.show', $this->group->id))
        ->assertInertia(fn (Assert $page): Assert => $page->where('my_contributions.0.arrears.minor', 400_000));
});

it('lets the treasurer set one up too, for the welfare fund', function (): void {
    $this->actingAs($this->treasurer->user)
        ->post(route('groups.schedules.store', $this->group->id), [...$this->form, 'name' => 'Welfare', 'purpose' => 'welfare'])
        ->assertSessionHasNoErrors();

    expect(($this->inGroup)(fn (): string => ContributionSchedule::query()->sole()->account_code))->toBe('2200');
});

it('needs no due day for a per-meeting schedule', function (): void {
    $this->actingAs($this->chair->user)
        ->post(route('groups.schedules.store', $this->group->id), [...$this->form, 'frequency' => 'per_meeting', 'due_day' => ''])
        ->assertSessionHasNoErrors();
});

it('refuses a weekday outside 1 to 7 for a weekly schedule', function (): void {
    $this->actingAs($this->chair->user)
        ->post(route('groups.schedules.store', $this->group->id), [...$this->form, 'frequency' => 'weekly', 'due_day' => '9'])
        ->assertSessionHasErrors('due_day');

    expect(($this->inGroup)(fn (): int => ContributionSchedule::query()->count()))->toBe(0);
});

it('validates the form', function (): void {
    $this->actingAs($this->chair->user)
        ->post(route('groups.schedules.store', $this->group->id), ['name' => 'X', 'amount' => 'lots', 'frequency' => 'yearly', 'purpose' => 'party'])
        ->assertSessionHasErrors(['name', 'amount', 'frequency', 'starts_on', 'purpose']);
});

it('keeps the secretary and ordinary members out', function (Closure $who): void {
    $actor = $who($this);

    $this->actingAs($actor->user)
        ->get(route('groups.contributions.index', $this->group->id))
        ->assertInertia(fn (Assert $page): Assert => $page->where('canManageSchedules', false));

    $this->actingAs($actor->user)
        ->post(route('groups.schedules.store', $this->group->id), $this->form)
        ->assertForbidden();
})->with([
    'secretary' => [fn ($test) => $test->secretary],
    'member' => [fn ($test) => $test->member],
]);

it('offers the form to the chairperson on a group with no schedule', function (): void {
    $this->actingAs($this->chair->user)
        ->get(route('groups.contributions.index', $this->group->id))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('canManageSchedules', true)
            ->where('schedules', [])
            ->where('frequencies', ['weekly', 'biweekly', 'monthly', 'per_meeting']));
});
