<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Models\ContributionSchedule;
use Carbon\CarbonImmutable;

// The next due date the home screens show (app SPEC §3.2): the first one on or after today.

it('finds the next due date', function (Frequency $frequency, ?int $dueDay, string $startsOn, ?string $endsOn, string $today, ?string $expected): void {
    $schedule = new ContributionSchedule([
        'frequency' => $frequency,
        'due_day' => $dueDay,
        'starts_on' => $startsOn,
        'ends_on' => $endsOn,
    ]);

    $next = GeneratePeriods::nextDueDate($schedule, CarbonImmutable::parse($today, 'Africa/Nairobi'));

    expect($next?->toDateString())->toBe($expected);
})->with([
    'monthly, later this month' => [Frequency::Monthly, 5, '2026-01-01', null, '2026-04-03', '2026-04-05'],
    'monthly, next month' => [Frequency::Monthly, 5, '2026-01-01', null, '2026-04-10', '2026-05-05'],
    'monthly, due today' => [Frequency::Monthly, 5, '2026-01-01', null, '2026-04-05', '2026-04-05'],
    'monthly, the 31st in February' => [Frequency::Monthly, 31, '2026-01-01', null, '2026-02-10', '2026-02-28'],
    'weekly on Mondays, from a Friday' => [Frequency::Weekly, 1, '2026-01-01', null, '2026-04-10', '2026-04-13'],
    'fortnightly, counted from the start' => [Frequency::Biweekly, 3, '2026-01-01', null, '2026-04-10', '2026-04-15'],
    'fortnightly, the day after one was due' => [Frequency::Biweekly, 3, '2026-01-01', null, '2026-04-02', '2026-04-15'],
    'fortnightly, due today' => [Frequency::Biweekly, 3, '2026-01-01', null, '2026-04-01', '2026-04-01'],
    'not started yet' => [Frequency::Monthly, 5, '2026-06-01', null, '2026-04-10', '2026-06-05'],
    'ends before the next one' => [Frequency::Monthly, 5, '2026-01-01', '2026-04-30', '2026-04-10', null],
    'per meeting' => [Frequency::PerMeeting, null, '2026-01-01', null, '2026-04-10', null],
]);
