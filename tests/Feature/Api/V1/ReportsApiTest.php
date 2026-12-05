<?php

declare(strict_types=1);

use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// Reports over API v1 (SPEC §13, §19): officials only.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    [$this->treasurer, $this->member] = resolve(CurrentGroup::class)->run($this->group, function (): array {
        $treasurer = Membership::factory()->role(MembershipRole::Treasurer)->for(User::factory())->create();
        $member = Membership::factory()->for(User::factory())->create();
        resolve(ChargeFine::class)->handle($member, Money::parse('500'), 'Late', CarbonImmutable::parse('2026-04-05'), $treasurer);

        return [$treasurer, $member];
    });
    resolve(CurrentGroup::class)->forget();
    $this->url = fn (string $report): string => "/api/v1/groups/{$this->group->id}/reports/{$report}";
});

it('gives officials the statements for the dates asked', function (): void {
    Sanctum::actingAs($this->treasurer->user);

    $this->getJson(($this->url)('trial-balance'))->assertOk()
        ->assertJsonPath('data.as_of', '2026-04-10')
        ->assertJsonPath('data.debit.minor', 50_000)
        ->assertJsonPath('data.credit.minor', 50_000);
    $this->getJson(($this->url)('income-statement?from=2026-04-06&to=2026-04-30'))->assertOk()
        ->assertJsonPath('data.from', '2026-04-06')
        ->assertJsonPath('data.total_income.minor', 0);
    $this->getJson(($this->url)('income-statement'))->assertOk()
        ->assertJsonPath('data.from', '2026-01-01')
        ->assertJsonPath('data.surplus.formatted', 'KES 500.00');
    $this->getJson(($this->url)('balance-sheet?as_of=2026-04-04'))->assertOk()
        ->assertJsonPath('data.total_assets.minor', 0);
    $this->getJson(($this->url)('loan-portfolio'))->assertOk()
        ->assertJsonPath('data.loans', 0)
        ->assertJsonPath('data.par30_bp', 0);
});

it('keeps members out and refuses dates the wrong way round', function (): void {
    Sanctum::actingAs($this->member->user);
    $this->getJson(($this->url)('trial-balance'))->assertForbidden();

    Sanctum::actingAs($this->treasurer->user);
    $this->getJson(($this->url)('income-statement?from=2026-04-10&to=2026-04-01'))->assertUnprocessable()->assertJsonValidationErrors('to');
    $this->getJson(($this->url)('balance-sheet?as_of=10-04-2026'))->assertUnprocessable();
});
