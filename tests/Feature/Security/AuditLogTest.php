<?php

declare(strict_types=1);

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// The audit log of officials' actions (SPEC §24).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);
    [$this->chair, $this->treasurer, $this->member] = ($this->inGroup)(function (): array {
        $official = fn (MembershipRole $role) => Membership::factory()->role($role)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2026-01-01']);

        return [$official(MembershipRole::Chairperson), $official(MembershipRole::Treasurer), Membership::factory()->for(User::factory())->create(['joined_at' => '2026-01-01'])];
    });
    $this->fine = ($this->inGroup)(fn (): Fine => resolve(ChargeFine::class)->handle($this->member, Money::parse('500'), 'Late', CarbonImmutable::parse('2026-04-05'), $this->chair));
    resolve(CurrentGroup::class)->forget();
});

/**
 * @return Collection<int, AuditLog>
 */
function auditLog(): Collection
{
    return resolve(CurrentGroup::class)->run(test()->group, fn (): Collection => AuditLog::query()->oldest('id')->get());
}

it('records what an official did on the web, and that a refused request was refused', function (): void {
    $this->actingAs($this->chair->user)
        ->post(route('groups.fines.store', $this->group->id), ['member_id' => $this->member->id, 'amount' => '100', 'reason' => 'Phone rang'])
        ->assertSessionHasNoErrors();
    $this->post(route('groups.fines.waiver.store', [$this->group->id, $this->fine->id]), ['reason' => 'Bus broke down'])->assertSessionHasNoErrors();
    // The one who asked can't also approve.
    $this->put(route('groups.fines.waiver.update', [$this->group->id, $this->fine->id]), ['approve' => true])->assertSessionHasErrors();
    $this->get(route('groups.fines.index', $this->group->id))->assertOk();

    expect(auditLog()->map(fn (AuditLog $e): array => [$e->action, $e->channel, $e->outcome, $e->subject])->all())->toBe([
        ['fines.store', 'web', 'done', null],
        ['fines.waiver.store', 'web', 'done', ['fine' => $this->fine->id]],
        ['fines.waiver.update', 'web', 'refused', ['fine' => $this->fine->id]],
    ])->and(auditLog()->first()->user_id)->toBe($this->chair->user_id)
        ->and(auditLog()->first()->membership_id)->toBe($this->chair->id);
});

it('records the app too, and never what was typed', function (): void {
    Sanctum::actingAs($this->treasurer->user);
    $this->postJson("/api/v1/groups/{$this->group->id}/fines/{$this->fine->id}/payments", ['amount_minor' => 20_000, 'method' => 'cash', 'received_on' => '2026-04-10'])->assertCreated();
    $this->postJson("/api/v1/groups/{$this->group->id}/fines/{$this->fine->id}/payments", ['amount_minor' => 900_000, 'method' => 'cash', 'received_on' => '2026-04-10'])->assertUnprocessable();

    $entries = auditLog();
    expect($entries->map(fn (AuditLog $e): array => [$e->action, $e->channel, $e->outcome, $e->status])->all())->toBe([
        ['fines.payments.store', 'api', 'done', 201],
        ['fines.payments.store', 'api', 'refused', 422],
    ])->and(json_encode($entries->toArray()))->not->toContain('20000')->not->toContain('900000');
});

it('leaves members\' own requests out', function (): void {
    $this->actingAs($this->member->user)
        ->post(route('groups.fines.store', $this->group->id), ['member_id' => $this->member->id, 'amount' => '1', 'reason' => 'x'])
        ->assertForbidden();

    expect(auditLog())->toBeEmpty();
});

it('shows the officials the log, newest first, and keeps members out', function (): void {
    $this->actingAs($this->chair->user)
        ->post(route('groups.fines.store', $this->group->id), ['member_id' => $this->member->id, 'amount' => '100', 'reason' => 'Phone rang']);

    $this->actingAs($this->treasurer->user)->get(route('groups.audit-log.index', $this->group->id))->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('groups/audit-log')
            ->has('entries.data', 1)
            ->where('entries.data.0.action', 'Charged a fine')
            ->where('entries.data.0.who', $this->chair->user->name)
            ->where('entries.data.0.outcome', 'done'));

    $this->actingAs($this->member->user)->get(route('groups.audit-log.index', $this->group->id))->assertForbidden();
});
