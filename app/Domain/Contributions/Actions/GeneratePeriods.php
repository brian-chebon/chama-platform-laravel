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

        foreach (self::dueDates($schedule->frequency, $schedule->due_day, $start, $end) as [$startsOn, $dueOn, $label]) {
            $period = ContributionPeriod::query()->firstOrCreate(
                ['schedule_id' => $schedule->getKey(), 'due_on' => $dueOn->toDateString()],
                ['starts_on' => $startsOn->toDateString(), 'label' => $label],
            );

            $created += $period->wasRecentlyCreated ? 1 : 0;
        }

        return $created;
    }

    /**
     * The next $count due dates of $schedule on or after $from (calendar schedules only), for planning ahead such as a
     * merry-go-round's payout days (SPEC §8).
     *
     * @return list<CarbonImmutable>
     */
    public static function upcomingDueDates(ContributionSchedule $schedule, CarbonImmutable $from, int $count): array
    {
        if ($schedule->frequency === Frequency::PerMeeting || $schedule->due_day === null || $count < 1) {
            return [];
        }

        $dates = [];
        // Generously far ahead; the loop stops at $count.
        foreach (self::dueDates($schedule->frequency, $schedule->due_day, $from, $from->addWeeks(2 * $count + 2)->addMonthsNoOverflow($count)) as [, $due]) {
            $dates[] = $due;

            if (count($dates) === $count) {
                break;
            }
        }

        return $dates;
    }

    /**
     * The schedule's first due date on or after $onOrAfter, or null when it has none (per meeting, or ended).
     *
     * Weekly and monthly dates follow the calendar. Fortnightly ones are counted from the schedule's start, so the
     * answer is the same whatever day it is asked.
     */
    public static function nextDueDate(ContributionSchedule $schedule, CarbonImmutable $onOrAfter): ?CarbonImmutable
    {
        if ($schedule->frequency === Frequency::PerMeeting || $schedule->due_day === null) {
            return null;
        }

        $start = CarbonImmutable::parse($schedule->starts_on->toDateString(), $onOrAfter->timezone);
        $from = $start->max($onOrAfter->startOfDay());

        if ($schedule->frequency === Frequency::Biweekly) {
            $first = $start->addDays(($schedule->due_day - $start->dayOfWeekIso + 7) % 7);
            $due = $first->addDays(14 * (int) max(0, ceil($first->diffInDays($from, false) / 14)));
        } else {
            $due = self::upcomingDueDates($schedule, $from, 1)[0] ?? null;
        }

        $ends = $schedule->ends_on === null ? null : CarbonImmutable::parse($schedule->ends_on->toDateString(), $onOrAfter->timezone);

        return $due === null || ($ends instanceof CarbonImmutable && $due->gt($ends)) ? null : $due;
    }

    /**
     * @return iterable<array{CarbonImmutable, CarbonImmutable, string}> start, due date and label of each period
     */
    private static function dueDates(Frequency $frequency, int $dueDay, CarbonImmutable $from, CarbonImmutable $to): iterable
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
