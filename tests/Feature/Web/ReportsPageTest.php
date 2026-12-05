<?php

declare(strict_types=1);

use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;

// The reports page and its CSV downloads (SPEC §16, §19).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
    [$this->chair, $this->member] = resolve(CurrentGroup::class)->run($this->group, function (): array {
        $chair = Membership::factory()->role(MembershipRole::Chairperson)->for(User::factory()->withTwoFactor())->create();
        $member = Membership::factory()->for(User::factory())->create();
        resolve(ChargeFine::class)->handle($member, Money::parse('500'), 'Late', CarbonImmutable::parse('2026-04-05'), $chair);

        return [$chair, $member];
    });
    resolve(CurrentGroup::class)->forget();
});

it('shows officials the four reports', function (): void {
    $this->actingAs($this->chair->user)->get(route('groups.reports.index', $this->group->id))->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('groups/reports')
            ->where('trialBalance.debit.formatted', 'KES 500.00')
            ->where('incomeStatement.surplus.formatted', 'KES 500.00')
            ->where('balanceSheet.total_funding.formatted', 'KES 500.00')
            ->where('loanPortfolio.loans', 0));
});

it('downloads a statement as CSV a spreadsheet can add up', function (): void {
    $response = $this->actingAs($this->chair->user)
        ->get(route('groups.reports.export', [$this->group->id, 'trial-balance', 'as_of' => '2026-04-10']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertDownload('umoja-women-group-trial-balance-2026-04-10.csv');
    $lines = array_map(str_getcsv(...), explode("\n", trim($response->streamedContent())));

    expect($lines[0])->toBe(['Code', 'Account', 'Debit', 'Credit'])
        ->and($lines)->toContain(['1200', 'Fines receivable', '500.00', '0.00'])
        ->and(end($lines))->toBe(['', 'Total', '500.00', '500.00']);
});

it('keeps members out', function (): void {
    $this->actingAs($this->member->user)->get(route('groups.reports.index', $this->group->id))->assertForbidden();
    $this->get(route('groups.reports.export', [$this->group->id, 'balance-sheet']))->assertForbidden();
});
