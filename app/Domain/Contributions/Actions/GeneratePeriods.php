<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Actions;

use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Models\ContributionPeriod;
use App\Domain\Contributions\Models\ContributionSchedule;
use Carbon\CarbonImmutable;

/**
 * Creates a schedule's periods whose due date has arrived. Safe to run any number of times.
 *
 * Monthly due days past the end of a short month fall on its last day (31 → 28 February). Per-meeting schedules get
 * their periods from meetings instead.
 */
final class GeneratePeriods
{
    /**
     * @return int the number of new periods
     */
    public function handle(ContributionSchedule $schedule, CarbonImmutable $until): int
    {
        if ($schedule->frequency === Frequency::PerMeeting || $schedule->due_day === null) {
            return 0;
        }

        $start = CarbonImmutable::parse($schedule->starts_on);
        $end = $schedule->ends_on === null ? $until : CarbonImmutable::parse($schedule->ends_on)->min($until);
        $created = 0;

        foreach ($this->dueDates($schedule->frequency, $schedule->due_day, $start, $end) as [$startsOn, $dueOn, $label]) {
            $period = ContributionPeriod::query()->firstOrCreate(
                ['schedule_id' => $schedule->getKey(), 'due_on' => $dueOn->toDateString()],
                ['starts_on' => $startsOn->toDateString(), 'label' => $label],
            );

            $created += $period->wasRecentlyCreated ? 1 : 0;
        }

        return $created;
    }

    /**
     * @return iterable<array{CarbonImmutable, CarbonImmutable, string}> start, due date and label of each period
     */
    private function dueDates(Frequency $frequency, int $dueDay, CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        if ($frequency === Frequency::Monthly) {
            for ($month = $from->startOfMonth(); $month->lte($to); $month = $month->addMonthNoOverflow()) {
                $due = $month->setDay(min($dueDay, $month->daysInMonth));

                if ($due->gte($from) && $due->lte($to)) {
                    yield [$month, $due, $month->format('M Y')];
                }
            }

            return;
        }

        $step = $frequency === Frequency::Weekly ? 7 : 14;
        $daysToFirst = ($dueDay - $from->dayOfWeekIso + 7) % 7;

        for ($due = $from->addDays($daysToFirst); $due->lte($to); $due = $due->addDays($step)) {
            yield [$due->subDays($step - 1), $due, $due->format('D j M Y')];
        }
    }
}
