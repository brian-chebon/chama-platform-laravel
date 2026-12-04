<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Actions;

use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\MerryGoRound\Enums\CycleStatus;
use App\Domain\MerryGoRound\Enums\OrderMethod;
use App\Domain\MerryGoRound\Enums\SlotStatus;
use App\Domain\MerryGoRound\Exceptions\InvalidMerryGoRound;
use App\Domain\MerryGoRound\Models\MgrCycle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;

/**
 * Starts a merry-go-round cycle (SPEC §8) on a schedule that pays into the pot (2100).
 *
 * Each member gets one slot. The order is the one given, or drawn at random here and kept. Slot n takes its pot on
 * the schedule's n-th due date on or after $firstPayout; the pot is the schedule's amount from every member.
 */
final readonly class StartCycle
{
    public function __construct(private Randomizer $random = new Randomizer) {}

    /**
     * @param  list<Membership>  $members  in payout order when $method is fixed
     *
     * @throws InvalidMerryGoRound
     */
    public function handle(
        ContributionSchedule $schedule,
        array $members,
        OrderMethod $method,
        string $name,
        Membership $official,
        CarbonImmutable $firstPayout,
    ): MgrCycle {
        $this->check($schedule, $members, $official, trim($name));

        if ($method === OrderMethod::Random) {
            $members = $this->random->shuffleArray($members);
        }

        $dates = GeneratePeriods::upcomingDueDates($schedule, $firstPayout, count($members));
        $pot = $schedule->amount_minor->multipliedBy(count($members));

        return DB::transaction(function () use ($schedule, $members, $method, $name, $official, $dates, $pot): MgrCycle {
            $cycle = MgrCycle::query()->create([
                'schedule_id' => $schedule->getKey(),
                'name' => trim($name),
                'order_method' => $method,
                'status' => CycleStatus::Active,
                'started_by' => $official->getKey(),
            ]);

            foreach ($members as $i => $member) {
                $cycle->slots()->create([
                    'member_id' => $member->getKey(),
                    'position' => $i + 1,
                    'payout_on' => $dates[$i]->toDateString(),
                    'amount_minor' => $pot,
                    'status' => SlotStatus::Pending,
                ]);
            }

            return $cycle->load('slots');
        });
    }

    /**
     * @param  list<Membership>  $members
     */
    private function check(ContributionSchedule $schedule, array $members, Membership $official, string $name): void
    {
        $fail = fn (string $why): InvalidMerryGoRound => InvalidMerryGoRound::because(__($why));

        if (! in_array($official->role, [MembershipRole::Chairperson, MembershipRole::Treasurer], true) || ! $official->isActive()) {
            throw $fail('Only the chairperson or the treasurer starts a merry-go-round.');
        }

        if ($name === '') {
            throw $fail('Give the cycle a name.');
        }

        if ($schedule->account() !== AccountCode::MerryGoRoundPot || ! $schedule->active) {
            throw $fail('A merry-go-round runs on an active schedule that pays into the merry-go-round pot.');
        }

        if ($schedule->frequency === Frequency::PerMeeting) {
            throw $fail('A merry-go-round needs a schedule with due dates, not one paid per meeting.');
        }

        if (count($members) < 2) {
            throw $fail('A merry-go-round needs at least two members.');
        }

        $ids = array_map(fn (Membership $m): string => $m->getKey(), $members);

        if (count(array_unique($ids)) !== count($ids)) {
            throw $fail('Each member takes one place.');
        }

        foreach ($members as $member) {
            if ($member->status !== MembershipStatus::Active) {
                throw InvalidMerryGoRound::because(__('Member :no isn\'t active.', ['no' => $member->member_no]));
            }
        }

        if (MgrCycle::query()->where('schedule_id', $schedule->getKey())->where('status', CycleStatus::Active)->exists()) {
            throw $fail('This schedule already has a cycle running.');
        }
    }
}
