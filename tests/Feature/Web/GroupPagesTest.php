<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Messaging\Sms\ArraySmsSender;
use App\Domain\Messaging\Sms\SmsSender;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;

// The web app's group pages (SPEC §16). Officials need 2FA to get in (SPEC §12), so they're made with it.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->app->instance(SmsSender::class, $this->sms = new ArraySmsSender);
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->treasurer, $this->member, $this->other, $this->schedule] = ($this->inGroup)(function (): array {
        $treasurer = Membership::factory()->role(MembershipRole::Treasurer)
            ->for(User::factory()->withTwoFactor()->create(['name' => 'Treasurer Test']))->create(['member_no' => '0001', 'joined_at' => '2026-01-01']);
        $member = Membership::factory()->for(User::factory()->create(['name' => 'Wanjiku Test']))->create(['member_no' => '0002', 'joined_at' => '2026-01-01']);
        $other = Membership::factory()->for(User::factory()->create(['name' => 'Otieno Test']))->create(['member_no' => '0003', 'joined_at' => '2026-01-01']);
        $schedule = resolve(CreateSchedule::class)->handle(
            'Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'),
        );
        resolve(GeneratePeriods::class)->handle($schedule, CarbonImmutable::now());

        return [$treasurer, $member, $other, $schedule];
    });

    resolve(CurrentGroup::class)->forget();

    $this->contributions = fn (): int => ($this->inGroup)(fn (): int => Contribution::query()->count());
});

describe('dashboard and starting a group', function (): void {
    it('sends a member straight to their first group', function (): void {
        $this->actingAs($this->member->user)
            ->get(route('dashboard'))
            ->assertRedirect(route('groups.show', $this->group->id));
    });

    it('offers someone with no group a form to start one', function (): void {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('dashboard')->where('groupTypes', ['chama', 'welfare', 'sacco']));
    });

    it('makes the founder the chairperson of the new group', function (): void {
        $founder = User::factory()->create();

        $response = $this->actingAs($founder)->post(route('groups.store'), ['name' => 'Tumaini Welfare', 'type' => 'welfare', 'locale' => 'sw']);

        $group = Group::query()->where('name', 'Tumaini Welfare')->sole();
        $response->assertRedirect(route('groups.show', $group->id));

        $membership = $founder->memberships()->sole();
        expect($membership->role)->toBe(MembershipRole::Chairperson)
            ->and($group->locale)->toBe('sw');
    });

    it('validates the new group', function (): void {
        $this->actingAs(User::factory()->create())
            ->post(route('groups.store'), ['name' => 'X', 'type' => 'club'])
            ->assertSessionHasErrors(['name', 'type']);
    });
});

describe('group home', function (): void {
    it('shows a member their balances and contributions, without the group totals', function (): void {
        $this->actingAs($this->member->user)
            ->get(route('groups.show', $this->group->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('groups/show')
                ->where('group.name', 'Umoja Women Group')
                ->where('membership.member_no', '0002')
                ->where('membership.id', $this->member->id)
                ->where('my_balances.savings.minor', 0)
                ->where('my_contributions.0.schedule.name', 'Monthly savings')
                ->where('my_contributions.0.expected.minor', 400_000)
                ->where('totals', null)
                ->where('currentGroup.id', $this->group->id)
                ->where('groups.0.name', 'Umoja Women Group'));
    });

    it('shows officials the group totals', function (): void {
        $this->actingAs($this->treasurer->user)
            ->get(route('groups.show', $this->group->id))
            ->assertInertia(fn (Assert $page): Assert => $page->where('totals.active_members', 3));
    });

    it('answers 404 to someone outside the group', function (): void {
        $this->actingAs(User::factory()->create())
            ->get(route('groups.show', $this->group->id))
            ->assertNotFound();
    });
});

describe('members', function (): void {
    it('lists the group and lets an official invite', function (): void {
        $this->actingAs($this->treasurer->user)
            ->get(route('groups.members.index', $this->group->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('groups/members')
                ->has('members.data', 3)
                ->where('canInvite', true)
                ->where('myMembershipId', $this->treasurer->id)
                ->where('invitableRoles', ['member']));
    });

    it('invites by phone from the web', function (): void {
        $this->actingAs($this->treasurer->user)
            ->from(route('groups.members.index', $this->group->id))
            ->post(route('groups.members.store', $this->group->id), ['name' => 'Akinyi Test', 'phone' => '0700 000 030'])
            ->assertRedirect(route('groups.members.index', $this->group->id))
            ->assertSessionHasNoErrors();

        expect(($this->inGroup)(fn (): Membership => Membership::query()->where('member_no', '0004')->sole())->status)
            ->toBe(MembershipStatus::Invited)
            ->and($this->sms->messagesTo('+254700000030'))->toHaveCount(1);
    });

    it('shows an invite the rules refuse as a form error', function (): void {
        $this->member->user->update(['phone' => '+254700000033']);

        $this->actingAs($this->treasurer->user)
            ->post(route('groups.members.store', $this->group->id), ['name' => 'Again', 'phone' => '+254700000033'])
            ->assertSessionHasErrors(['phone' => 'This person is already in the group as member 0002.']);
    });

    it('does not let ordinary members invite', function (): void {
        $this->actingAs($this->member->user)
            ->get(route('groups.members.index', $this->group->id))
            ->assertInertia(fn (Assert $page): Assert => $page->where('canInvite', false)->where('invitableRoles', []));

        $this->actingAs($this->member->user)
            ->post(route('groups.members.store', $this->group->id), ['name' => 'Akinyi Test', 'phone' => '0700000030'])
            ->assertForbidden();
    });
});

describe('contributions', function (): void {
    it('shows the treasurer every member\'s standing and the record form', function (): void {
        $this->actingAs($this->treasurer->user)
            ->get(route('groups.contributions.index', $this->group->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('groups/contributions')
                ->where('schedule', $this->schedule->id)
                ->has('rows', 3)
                ->where('rows.1.member.name', 'Wanjiku Test')
                ->where('rows.1.arrears.minor', 400_000)
                ->where('canRecord', true)
                ->has('recent', 0));
    });

    it('lays the schedule out as members × periods, payments covering the oldest period first', function (): void {
        $this->actingAs($this->treasurer->user)->post(route('groups.contributions.store', $this->group->id), [
            'member_id' => $this->member->id,
            'schedule_id' => $this->schedule->id,
            'amount' => '1,500',
            'received_on' => '2026-04-10',
            'idempotency_key' => '01JE6Q4M2Z0000000000000778',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->treasurer->user)
            ->get(route('groups.contributions.index', $this->group->id))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('schedules.0.frequency', 'monthly')
                ->where('periods.due', ['2026-01-05', '2026-02-05', '2026-03-05', '2026-04-05'])
                ->where('periods.earlier', 0)
                ->has('rows.1.cells', 4)
                ->where('rows.1.cells.0.status', 'paid')
                ->where('rows.1.cells.1.status', 'part')
                ->where('rows.1.cells.1.covered.minor', 50_000)
                ->where('rows.1.cells.1.expected.formatted', 'KES 1,000.00')
                ->where('rows.1.cells.2.status', 'unpaid')
                ->where('rows.1.paid.minor', 150_000)
                ->where('rows.1.arrears.minor', 250_000)
                ->where('rows.2.cells.0.status', 'unpaid'));
    });

    it('records cash once, even when the form is sent twice', function (): void {
        $form = [
            'member_id' => $this->member->id,
            'schedule_id' => $this->schedule->id,
            'amount' => '1,500',
            'received_on' => '2026-04-10',
            'idempotency_key' => '01JE6Q4M2Z0000000000000777',
        ];

        $this->actingAs($this->treasurer->user)
            ->post(route('groups.contributions.store', $this->group->id), $form)
            ->assertRedirect(route('groups.contributions.index', ['group' => $this->group->id, 'schedule' => $this->schedule->id]))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->treasurer->user)->post(route('groups.contributions.store', $this->group->id), $form);

        $contribution = ($this->inGroup)(fn (): Contribution => Contribution::query()->sole());
        expect($contribution->amount_minor->minor)->toBe(150_000)
            ->and($contribution->recorded_by)->toBe($this->treasurer->id);
    });

    it('reads an amount typed with a lower-case currency', function (): void {
        $this->actingAs($this->treasurer->user)
            ->post(route('groups.contributions.store', $this->group->id), [
                'member_id' => $this->member->id,
                'schedule_id' => $this->schedule->id,
                'amount' => 'kes 500',
                'received_on' => '2026-04-10',
                'idempotency_key' => '01JE6Q4M2Z0000000000000781',
            ])
            ->assertSessionHasNoErrors();

        expect(($this->inGroup)(fn (): Contribution => Contribution::query()->sole())->amount_minor->format())->toBe('KES 500.00');
    });

    it('refuses an amount it cannot read and a date in the future', function (): void {
        $this->actingAs($this->treasurer->user)
            ->post(route('groups.contributions.store', $this->group->id), [
                'member_id' => $this->member->id,
                'schedule_id' => $this->schedule->id,
                'amount' => 'a lot',
                'received_on' => '2026-04-11',
                'idempotency_key' => '01JE6Q4M2Z0000000000000778',
            ])
            ->assertSessionHasErrors(['amount', 'received_on']);

        expect(($this->contributions)())->toBe(0);
    });

    it('shows an ordinary member only their own row, and no form', function (): void {
        $this->actingAs($this->member->user)
            ->get(route('groups.contributions.index', $this->group->id))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('rows', 1)
                ->where('rows.0.member.id', $this->member->id)
                ->where('canRecord', false));

        $this->actingAs($this->member->user)
            ->post(route('groups.contributions.store', $this->group->id), [
                'member_id' => $this->member->id,
                'schedule_id' => $this->schedule->id,
                'amount' => '100',
                'received_on' => '2026-04-10',
                'idempotency_key' => '01JE6Q4M2Z0000000000000779',
            ])
            ->assertForbidden();
    });

    it('refuses a member of another group', function (): void {
        $elsewhere = $this->createGroupWithChart();
        $stranger = resolve(CurrentGroup::class)->run($elsewhere, fn (): Membership => Membership::factory()->create());

        $this->actingAs($this->treasurer->user)
            ->post(route('groups.contributions.store', $this->group->id), [
                'member_id' => $stranger->id,
                'schedule_id' => $this->schedule->id,
                'amount' => '100',
                'received_on' => '2026-04-10',
                'idempotency_key' => '01JE6Q4M2Z0000000000000780',
            ])
            ->assertSessionHasErrors('member_id');
    });
});
