<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Actions\VoidContribution;
use App\Domain\Contributions\ContributionArrears;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Grid\ContributionGrid;
use App\Domain\Contributions\Grid\GridCell;
use App\Domain\Contributions\Grid\GridData;
use App\Domain\Contributions\Grid\GridRow;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Contributions\Models\ContributionScheduleOverride;
use App\Domain\Groups\Models\Membership;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;

// The members × periods grid (SPEC §16): a member's paid total covers their periods oldest first.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->member = Membership::factory()->create(['joined_at' => '2025-12-01']);
    // Due on the 5th: Jan, Feb, Mar and Apr 2026 are due by today.
    $this->monthly = gridSchedule('Monthly savings', '1000', Frequency::Monthly, 5);
});

function gridSchedule(string $name, string $amount, Frequency $frequency, int $dueDay, string $from = '2026-01-01'): ContributionSchedule
{
    $schedule = resolve(CreateSchedule::class)->handle($name, Money::parse($amount), $frequency, $dueDay, CarbonImmutable::parse($from));
    resolve(GeneratePeriods::class)->handle($schedule, CarbonImmutable::now());

    return $schedule;
}

function gridPay(Membership $member, ContributionSchedule $schedule, string $amount, string $on = '2026-04-01'): Contribution
{
    return resolve(RecordContribution::class)->handle(
        $member, $schedule, Money::parse($amount), PaymentMethod::Cash, CarbonImmutable::parse($on),
    );
}

function buildGrid(ContributionSchedule $schedule, Membership ...$members): GridData
{
    return resolve(ContributionGrid::class)->build($schedule, CarbonImmutable::now(), $members);
}

/**
 * @param  list<GridCell>  $cells
 * @return list<string>
 */
function cellSummary(array $cells): array
{
    return array_map(fn (GridCell $cell): string => "{$cell->status->value}:{$cell->covered->minor}/{$cell->expected->minor}", $cells);
}

it('covers the oldest periods first', function (): void {
    gridPay($this->member, $this->monthly, '1500', '2026-03-20');
    gridPay($this->member, $this->monthly, '1000', '2026-04-08');

    $grid = buildGrid($this->monthly, $this->member);

    expect(array_map(fn (CarbonImmutable $due): string => $due->toDateString(), $grid->dueDates))
        ->toBe(['2026-01-05', '2026-02-05', '2026-03-05', '2026-04-05'])
        ->and($grid->earlier)->toBe(0)
        ->and(cellSummary($grid->rows[0]->cells))
        ->toBe(['paid:100000/100000', 'paid:100000/100000', 'part:50000/100000', 'unpaid:0/100000'])
        ->and($grid->rows[0]->standing->arrears()->minor)->toBe(150_000);
});

it('shows paying ahead as an advance, not as extra periods', function (): void {
    gridPay($this->member, $this->monthly, '5000');

    $row = buildGrid($this->monthly, $this->member)->rows[0];

    expect(cellSummary($row->cells))->each->toStartWith('paid:')
        ->and($row->standing->advance()->minor)->toBe(100_000);
});

it('expects nothing for periods due before the member joined', function (): void {
    $late = Membership::factory()->create(['joined_at' => '2026-02-20']);
    gridPay($late, $this->monthly, '1000');

    expect(cellSummary(buildGrid($this->monthly, $late)->rows[0]->cells))
        ->toBe(['none:0/0', 'none:0/0', 'paid:100000/100000', 'unpaid:0/100000']);
});

it('uses a member\'s override amount, and expects nothing from someone excused', function (): void {
    $half = Membership::factory()->create(['joined_at' => '2025-12-01']);
    $excused = Membership::factory()->create(['joined_at' => '2025-12-01']);
    foreach ([[$half, 50_000], [$excused, 0]] as [$member, $minor]) {
        ContributionScheduleOverride::query()->create(['schedule_id' => $this->monthly->id, 'member_id' => $member->id, 'amount_minor' => $minor]);
    }
    gridPay($half, $this->monthly, '750');

    $grid = buildGrid($this->monthly->fresh(), $half, $excused);

    expect(cellSummary($grid->rows[0]->cells))->toBe(['paid:50000/50000', 'part:25000/50000', 'unpaid:0/50000', 'unpaid:0/50000'])
        ->and(cellSummary($grid->rows[1]->cells))->each->toBe('none:0/0');
});

it('leaves out voided payments and payments after the date', function (): void {
    resolve(VoidContribution::class)->handle(gridPay($this->member, $this->monthly, '1000'), 'Wrong member');
    gridPay($this->member, $this->monthly, '1000', '2026-04-09');

    $grid = resolve(ContributionGrid::class)->build($this->monthly, CarbonImmutable::parse('2026-04-06'), [$this->member]);

    expect(cellSummary($grid->rows[0]->cells))->each->toEndWith('0/100000')
        ->and(cellSummary($grid->rows[0]->cells))->each->toStartWith('unpaid:');
});

it('shows the latest periods and keeps an old shortfall in the old periods', function (): void {
    $weekly = gridSchedule('Weekly welfare', '100', Frequency::Weekly, 1);
    // 14 Mondays are due by 10 Apr; 11 weeks are paid, so the last three are owed.
    gridPay($this->member, $weekly, '1100');

    $grid = resolve(ContributionGrid::class)->build($weekly, CarbonImmutable::now(), [$this->member], columns: 4);

    expect($grid->earlier)->toBe(10)
        ->and(array_map(fn (CarbonImmutable $due): string => $due->toDateString(), $grid->dueDates))
        ->toBe(['2026-03-16', '2026-03-23', '2026-03-30', '2026-04-06'])
        ->and(cellSummary($grid->rows[0]->cells))->toBe(['paid:10000/10000', 'unpaid:0/10000', 'unpaid:0/10000', 'unpaid:0/10000'])
        ->and($grid->rows[0]->standing->arrears()->minor)->toBe(30_000);
});

it('returns rows in the order given, with no columns before the first due date', function (): void {
    $future = gridSchedule('Next year', '1000', Frequency::Monthly, 5, '2027-01-01');
    $other = Membership::factory()->create(['joined_at' => '2025-12-01']);

    $grid = buildGrid($future, $other, $this->member);

    expect($grid->dueDates)->toBe([])
        ->and(array_map(fn (GridRow $row) => $row->member->id, $grid->rows))->toBe([$other->id, $this->member->id])
        ->and($grid->rows[0]->cells)->toBe([]);
});

it('always adds up to the member\'s standing', function (int $seed): void {
    mt_srand($seed);
    $members = [];

    foreach (range(1, 4) as $i) {
        $member = $members[] = Membership::factory()->create(['joined_at' => sprintf('2026-0%d-%02d', mt_rand(1, 3), mt_rand(1, 28))]);
        if (mt_rand(0, 1) === 1) {
            ContributionScheduleOverride::query()->create(['schedule_id' => $this->monthly->id, 'member_id' => $member->id, 'amount_minor' => mt_rand(1, 20) * 5_000]);
        }
        for ($payments = mt_rand(0, 4); $payments > 0; $payments--) {
            gridPay($member, $this->monthly, (string) (mt_rand(1, 1500)), sprintf('2026-0%d-%02d', mt_rand(1, 4), mt_rand(1, 9)));
        }
    }

    $schedule = $this->monthly->fresh();
    $grid = resolve(ContributionGrid::class)->build($schedule, CarbonImmutable::now(), $members, columns: 100);
    $standing = resolve(ContributionArrears::class)->forSchedule($schedule, CarbonImmutable::now(), array_map(fn (Membership $m): string => $m->id, $members));

    foreach ($grid->rows as $row) {
        $expected = array_sum(array_map(fn (GridCell $cell): int => $cell->expected->minor, $row->cells));
        $covered = array_sum(array_map(fn (GridCell $cell): int => $cell->covered->minor, $row->cells));
        $memberStanding = $standing[$row->member->id];

        expect($expected)->toBe($memberStanding->expected->minor)
            ->and($expected - $covered)->toBe($memberStanding->arrears()->minor)
            ->and($covered + $memberStanding->advance()->minor)->toBe($memberStanding->paid->minor);
    }
})->with(range(1, 8));
