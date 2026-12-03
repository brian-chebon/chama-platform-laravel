<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Grid;

use App\Domain\Contributions\ContributionArrears;
use App\Domain\Contributions\MemberArrears;
use App\Domain\Contributions\Models\ContributionPeriod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * The contributions grid (SPEC §16): members × periods for one schedule.
 *
 * A payment isn't tied to a period, so each member's paid total covers their periods oldest first, the way a treasurer
 * reads a member's card; what is left after the last due period is an advance. A row therefore always adds up to the
 * member's standing from ContributionArrears (expected − paid), which comes back alongside the cells.
 *
 * Only periods due by the date count, and only the latest few are returned as columns. The allocation still runs over
 * every period, so an old shortfall shows in the old period and doesn't move into the visible ones.
 */
final readonly class ContributionGrid
{
    public const int COLUMNS = 12;

    public function __construct(private ContributionArrears $arrears) {}

    /**
     * @param  iterable<Membership>  $members  the rows, in display order
     */
    public function build(ContributionSchedule $schedule, CarbonImmutable $asOf, iterable $members, int $columns = self::COLUMNS): GridData
    {
        $schedule->loadMissing('overrides');
        $members = is_array($members) ? $members : iterator_to_array($members, false);

        /** @var list<CarbonImmutable> $dueDates */
        $dueDates = array_values(ContributionPeriod::query()
            ->where('schedule_id', $schedule->getKey())
            ->whereDate('due_on', '<=', $asOf->toDateString())
            ->oldest('due_on')
            ->pluck('due_on')
            ->map(fn (mixed $date): CarbonImmutable => CarbonImmutable::parse($date instanceof Carbon ? $date->toDateString() : (string) $date))
            ->all());

        $standing = $this->arrears->forSchedule($schedule, $asOf, array_values(array_map(fn (Membership $m): string => $m->getKey(), $members)));
        $shown = max(0, count($dueDates) - $columns);
        $rows = [];

        foreach ($members as $member) {
            $memberStanding = $standing[$member->getKey()] ?? new MemberArrears($member->getKey(), Money::zero(), Money::zero());
            $cells = $this->allocate($dueDates, $member, $schedule->amountFor($member), $memberStanding->paid);

            $rows[] = new GridRow($member, $memberStanding, array_slice($cells, $shown));
        }

        return new GridData(array_slice($dueDates, $shown), $shown, $rows);
    }

    /**
     * Spreads a paid total over the periods a member owes, oldest first.
     *
     * @param  list<CarbonImmutable>  $dueDates
     * @return list<GridCell> one per due date
     */
    private function allocate(array $dueDates, Membership $member, Money $perPeriod, Money $paid): array
    {
        $joined = $member->joined_at === null ? null : CarbonImmutable::parse($member->joined_at->toDateString());
        $left = $paid;
        $cells = [];

        foreach ($dueDates as $due) {
            $owed = ! $joined instanceof CarbonImmutable || $joined->lte($due);

            if (! $owed || ! $perPeriod->isPositive()) {
                $cells[] = new GridCell(CellStatus::None, Money::zero(), Money::zero());

                continue;
            }

            $covered = $left->isPositive() ? Money::min($left, $perPeriod) : Money::zero();
            $left = $left->minus($covered);

            $cells[] = new GridCell(match (true) {
                $covered->equals($perPeriod) => CellStatus::Paid,
                $covered->isPositive() => CellStatus::Part,
                default => CellStatus::Unpaid,
            }, $perPeriod, $covered);
        }

        return $cells;
    }
}
