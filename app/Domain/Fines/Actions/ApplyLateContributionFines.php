<?php

declare(strict_types=1);

namespace App\Domain\Fines\Actions;

use App\Domain\Contributions\Grid\CellStatus;
use App\Domain\Contributions\Grid\ContributionGrid;
use App\Domain\Contributions\Models\ContributionPeriod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The daily run for late-contribution rules in the current group (SPEC §6).
 *
 * A period's deadline is its due date plus the rule's grace days. Once that day has ended, every member whose period
 * was still not fully paid by then gets one fine, dated the day after. "Paid by then" means contributions received on
 * or before the deadline, spread oldest period first as on the contributions grid, so the answer never changes with
 * the day the run happens: running it twice, or a day late, charges the same fines.
 */
final readonly class ApplyLateContributionFines
{
    public function __construct(private ContributionGrid $grids, private ChargeFine $charge) {}

    /**
     * Checks the deadlines that ended before $today and returns how many fines it charged.
     */
    public function handle(CarbonImmutable $today): int
    {
        $lastDeadline = $today->startOfDay()->subDay();
        $charged = 0;

        $rules = FineRule::query()
            ->where('type', FineRuleType::LateContribution)
            ->where('active', true)
            ->with('schedule')
            ->get();

        foreach ($rules as $rule) {
            $schedule = $rule->schedule;

            if (! $schedule instanceof ContributionSchedule || ! $schedule->active) {
                continue;
            }

            // From the rule's start, or the day after the last deadline already checked, whichever is later.
            $from = $rule->applied_through === null
                ? $this->day($rule->starts_on)
                : $this->day($rule->starts_on)->max($this->day($rule->applied_through)->addDay());

            if ($from->gt($lastDeadline)) {
                continue;
            }

            // Deadlines in [from, lastDeadline] belong to periods due grace_days earlier.
            $periods = ContributionPeriod::query()
                ->where('schedule_id', $schedule->getKey())
                ->whereDate('due_on', '>=', $from->subDays($rule->grace_days)->toDateString())
                ->whereDate('due_on', '<=', $lastDeadline->subDays($rule->grace_days)->toDateString())
                ->oldest('due_on')
                ->get();

            foreach ($periods as $period) {
                $charged += $this->finePeriod($rule, $schedule, $period);
            }

            $rule->forceFill(['applied_through' => $lastDeadline->toDateString()])->save();
        }

        return $charged;
    }

    private function finePeriod(FineRule $rule, ContributionSchedule $schedule, ContributionPeriod $period): int
    {
        $due = $this->day($period->due_on);
        $deadline = $due->addDays($rule->grace_days);

        $members = Membership::query()
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::Suspended])
            ->orderBy('member_no')
            ->get();

        // Every period due by the deadline, so payments are spread over them exactly as the grid does.
        $grid = $this->grids->build($schedule, $deadline, $members, PHP_INT_MAX);
        $column = array_search($due->toDateString(), array_map(fn (CarbonImmutable $d): string => $d->toDateString(), $grid->dueDates), true);

        if ($column === false) {
            return 0;
        }

        $already = Fine::query()
            ->where('rule_id', $rule->getKey())
            ->where('period_id', $period->getKey())
            ->pluck('member_id')
            ->flip();

        $charged = 0;

        foreach ($grid->rows as $row) {
            $cell = $row->cells[$column];

            if (! in_array($cell->status, [CellStatus::Unpaid, CellStatus::Part], true) || $already->has($row->member->getKey())) {
                continue;
            }

            $amount = $rule->amountFor($cell->expected);

            if (! $amount->isPositive()) {
                continue;
            }

            $this->charge->handle(
                $row->member,
                $amount,
                "{$rule->name}: {$schedule->name}, {$period->label}",
                $deadline->addDay(),
                rule: $rule,
                period: $period,
            );
            $charged++;
        }

        return $charged;
    }

    private function day(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString());
    }
}
