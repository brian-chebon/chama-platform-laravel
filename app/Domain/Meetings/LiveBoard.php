<?php

declare(strict_types=1);

namespace App\Domain\Meetings;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * Live mode (SPEC §9, §15): on the meeting day, while the meeting is open, everyone sees how many are marked and the
 * money counted that day rise as officials mark attendance and the treasurer records cash. Totals only: who paid what
 * stays on the pages that check who may see it. The web page and the app read the same board.
 */
final readonly class LiveBoard
{
    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * Null on any other day, or once the meeting is closed or cancelled.
     *
     * @return array{day: string, members: int, collected: Money, payments: int}|null
     */
    public function for(Meeting $meeting): ?array
    {
        $timezone = $this->currentGroup->get()->timezone;
        $day = CarbonImmutable::instance($meeting->scheduled_at)->setTimezone($timezone)->toDateString();

        if ($meeting->status !== MeetingStatus::Scheduled || $day !== CarbonImmutable::now($timezone)->toDateString()) {
            return null;
        }

        $today = Contribution::query()->counted()->where('received_on', $day);

        return [
            'day' => $day,
            'members' => Membership::query()->active()->count(),
            'collected' => Money::ofMinor((int) (clone $today)->sum('amount_minor')),
            'payments' => $today->count(),
        ];
    }
}
