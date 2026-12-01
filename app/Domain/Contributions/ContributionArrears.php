<?php

declare(strict_types=1);

namespace App\Domain\Contributions;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionPeriod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * Arrears = expected − paid (SPEC §6).
 *
 * Expected: for each period due on or before the date, the schedule amount (or the member's override), for members who
 * had joined by the due date and haven't exited. Paid: the member's contributions to the schedule that aren't voided.
 * Paying ahead shows as an advance rather than negative arrears.
 */
final class ContributionArrears
{
    public function forMember(ContributionSchedule $schedule, Membership $member, CarbonImmutable $asOf): MemberArrears
    {
        return $this->forSchedule($schedule, $asOf, [$member->getKey()])[$member->getKey()]
            ?? new MemberArrears($member->getKey(), Money::zero(), Money::zero());
    }

    /**
     * @param  list<string>|null  $memberIds  null for every member
     * @return array<string, MemberArrears> keyed by member ID
     */
    public function forSchedule(ContributionSchedule $schedule, CarbonImmutable $asOf, ?array $memberIds = null): array
    {
        $schedule->loadMissing('overrides');

        $dueDates = ContributionPeriod::query()
            ->where('schedule_id', $schedule->getKey())
            ->whereDate('due_on', '<=', $asOf->toDateString())
            ->pluck('due_on')
            ->map(fn (mixed $date): CarbonImmutable => CarbonImmutable::parse($date instanceof Carbon ? $date->toDateString() : (string) $date));

        $members = Membership::query()
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::Suspended])
            ->when($memberIds !== null, fn ($q) => $q->whereKey($memberIds))
            ->get();

        $paid = Contribution::query()
            ->counted()
            ->where('schedule_id', $schedule->getKey())
            ->whereDate('received_on', '<=', $asOf->toDateString())
            ->when($memberIds !== null, fn ($q) => $q->whereIn('member_id', $memberIds))
            ->groupBy('member_id')
            ->selectRaw('member_id, SUM(amount_minor) AS total')
            ->toBase()
            ->pluck('total', 'member_id');

        $result = [];

        foreach ($members as $member) {
            $joined = $member->joined_at === null ? null : CarbonImmutable::parse($member->joined_at->toDateString());
            $periodsOwed = $dueDates->filter(fn (CarbonImmutable $due): bool => ! $joined instanceof CarbonImmutable || $joined->lte($due))->count();
            $expected = $schedule->amountFor($member)->multipliedBy($periodsOwed);

            $result[$member->getKey()] = new MemberArrears(
                $member->getKey(),
                $expected,
                Money::ofMinor((int) ($paid[$member->getKey()] ?? 0)),
            );
        }

        return $result;
    }
}
