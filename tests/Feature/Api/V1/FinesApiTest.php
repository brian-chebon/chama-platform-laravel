<?php

declare(strict_types=1);

use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// Fines over API v1 (SPEC §6, §13).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);
    [$this->chair, $this->treasurer, $this->member, $this->other] = ($this->inGroup)(fn (): array => [
        Membership::factory()->role(MembershipRole::Chairperson)->for(User::factory())->create(),
        Membership::factory()->role(MembershipRole::Treasurer)->for(User::factory())->create(),
        Membership::factory()->for(User::factory())->create(),
        Membership::factory()->for(User::factory())->create(),
    ]);
    [$this->mine, $this->theirs] = ($this->inGroup)(fn (): array => [
        resolve(ChargeFine::class)->handle($this->member, Money::parse('500'), 'Late', CarbonImmutable::parse('2026-04-05'), $this->chair),
        resolve(ChargeFine::class)->handle($this->other, Money::parse('200'), 'Noise', CarbonImmutable::parse('2026-04-05'), $this->chair),
    ]);
    resolve(CurrentGroup::class)->forget();
    $this->url = fn (string $path = ''): string => "/api/v1/groups/{$this->group->id}/{$path}";
});

it('shows members their own fines and officials everyone\'s', function (): void {
    Sanctum::actingAs($this->member->user);
    $this->getJson(($this->url)('fines'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.reason', 'Late');

    Sanctum::actingAs($this->chair->user);
    $this->getJson(($this->url)('fines'))->assertOk()->assertJsonCount(2, 'data');
    $this->getJson(($this->url)("fines?member={$this->other->id}"))->assertJsonCount(1, 'data');
});

it('charges, takes part payment from the treasurer only, and refuses an overpayment', function (): void {
    Sanctum::actingAs($this->chair->user);
    $this->postJson(($this->url)('fines'), ['member_id' => $this->member->id, 'amount_minor' => 10_000, 'reason' => 'Phone rang'])
        ->assertCreated()->assertJsonPath('data.status', 'outstanding');
    $this->postJson(($this->url)("fines/{$this->mine->id}/payments"), ['amount_minor' => 100, 'method' => 'cash', 'received_on' => '2026-04-10'])->assertForbidden();

    Sanctum::actingAs($this->treasurer->user);
    $this->postJson(($this->url)("fines/{$this->mine->id}/payments"), ['amount_minor' => 20_000, 'method' => 'mpesa', 'received_on' => '2026-04-10'])
        ->assertCreated()
        ->assertJsonPath('data.paid.minor', 20_000)
        ->assertJsonPath('data.remaining.minor', 30_000)
        ->assertJsonPath('data.payments.0.method', 'mpesa');
    $this->postJson(($this->url)("fines/{$this->mine->id}/payments"), ['amount_minor' => 40_000, 'method' => 'cash', 'received_on' => '2026-04-10'])
        ->assertUnprocessable()->assertJsonPath('code', 'domain_rule');

    Sanctum::actingAs($this->member->user);
    $this->postJson(($this->url)('fines'), ['member_id' => $this->other->id, 'amount_minor' => 100, 'reason' => 'x'])->assertForbidden();
});

it('waives with two officials, showing the waiting request to the other', function (): void {
    Sanctum::actingAs($this->chair->user);
    $this->postJson(($this->url)("fines/{$this->theirs->id}/waiver"), ['reason' => 'Was at a funeral'])->assertOk()
        ->assertJsonPath('data.waiver.reason', 'Was at a funeral');
    $this->putJson(($this->url)("fines/{$this->theirs->id}/waiver"), ['approve' => true])->assertUnprocessable();

    Sanctum::actingAs($this->treasurer->user);
    $this->getJson(($this->url)("fines?member={$this->other->id}"))->assertJsonPath('data.0.waiver.maker', $this->chair->user->name);
    $this->putJson(($this->url)("fines/{$this->theirs->id}/waiver"), ['approve' => true])->assertOk()->assertJsonPath('data.status', 'waived');
});

it('lets every member read the rules, and only the chair or treasurer change them', function (): void {
    Sanctum::actingAs($this->treasurer->user);
    $rule = $this->postJson(($this->url)('fine-rules'), ['name' => 'Missed meeting', 'type' => 'absence', 'amount_minor' => 20_000])
        ->assertCreated()->assertJsonPath('data.active', true)->json('data.id');
    $this->putJson(($this->url)("fine-rules/{$rule}"), ['active' => false])->assertOk()->assertJsonPath('data.active', false);

    Sanctum::actingAs($this->member->user);
    $this->getJson(($this->url)('fine-rules'))->assertOk()->assertJsonPath('data.0.name', 'Missed meeting');
    $this->putJson(($this->url)("fine-rules/{$rule}"), ['active' => true])->assertForbidden();
    expect(($this->inGroup)(fn (): bool => FineRule::query()->sole()->active))->toBeFalse()
        ->and(($this->inGroup)(fn (): int => Fine::query()->count()))->toBe(2);
});
