<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Actions;

use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Events\MeetingUpdated;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendance;
use App\Domain\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * An official closes a meeting once it has started (SPEC §6, §9). In one transaction:
 *
 * - every member who belonged to the group that day and has no mark is marked absent;
 * - the group's active absence rules fine each absent member, and its late-arrival rules each late one, dated the
 *   meeting day (an apology is never fined), one fine per rule, member and meeting;
 * - the meeting becomes held, and its attendance final.
 *
 * @phpstan-type Closed array{meeting: Meeting, marked_absent: int, fines: int}
 */
final readonly class CloseMeeting
{
    public function __construct(private ChargeFine $chargeFine, private CurrentGroup $currentGroup, private Notifier $notifier) {}

    /**
     * @return Closed
     *
     * @throws MeetingRefused
     */
    public function handle(Meeting $meeting, Membership $by): array
    {
        MeetingPermissions::mustRun($by);

        return DB::transaction(function () use ($meeting, $by): array {
            $locked = Meeting::query()->lockForUpdate()->whereKey($meeting->getKey())->firstOrFail();

            if (! $locked->isScheduled()) {
                throw MeetingRefused::notScheduled();
            }

            if ($locked->scheduled_at->isFuture()) {
                throw MeetingRefused::notYet();
            }

            $day = CarbonImmutable::instance($locked->scheduled_at)->setTimezone($this->currentGroup->get()->timezone)->startOfDay();
            $markedAbsent = $this->markTheRestAbsent($locked, $day, $by);
            $fines = $this->charge($locked, $day, $by);

            $locked->forceFill(['status' => MeetingStatus::Held, 'closed_at' => now(), 'closed_by' => $by->getKey()])->save();
            $this->notifier->live(new MeetingUpdated($locked));

            return ['meeting' => $locked, 'marked_absent' => $markedAbsent, 'fines' => $fines];
        });
    }

    private function markTheRestAbsent(Meeting $meeting, CarbonImmutable $day, Membership $by): int
    {
        $marked = MeetingAttendance::query()->where('meeting_id', $meeting->getKey())->pluck('member_id');
        $missing = Membership::query()
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::Suspended])
            ->whereDate('joined_at', '<=', $day->toDateString())
            ->whereNotIn('id', $marked)
            ->pluck('id');

        foreach ($missing as $memberId) {
            MeetingAttendance::query()->create([
                'meeting_id' => $meeting->getKey(),
                'member_id' => $memberId,
                'status' => AttendanceStatus::Absent,
                'marked_by' => $by->getKey(),
            ]);
        }

        return $missing->count();
    }

    private function charge(Meeting $meeting, CarbonImmutable $day, Membership $by): int
    {
        $rules = FineRule::query()
            ->where('active', true)
            ->whereIn('type', [FineRuleType::Absence, FineRuleType::LateArrival])
            ->whereDate('starts_on', '<=', $day->toDateString())
            ->whereNotNull('amount_minor')
            ->get();

        if ($rules->isEmpty()) {
            return 0;
        }

        $fined = 0;
        $attendance = MeetingAttendance::query()
            ->with('member')
            ->where('meeting_id', $meeting->getKey())
            ->whereIn('status', [AttendanceStatus::Absent, AttendanceStatus::Late])
            ->get();

        foreach ($attendance as $mark) {
            $type = $mark->status === AttendanceStatus::Absent ? FineRuleType::Absence : FineRuleType::LateArrival;

            foreach ($rules->where('type', $type) as $rule) {
                if ($rule->amount_minor === null || ! in_array($mark->member->status, [MembershipStatus::Active, MembershipStatus::Suspended], true)) {
                    continue;
                }

                $this->chargeFine->handle(
                    $mark->member,
                    $rule->amount_minor,
                    ($type === FineRuleType::Absence ? __('Absent from :meeting', ['meeting' => $meeting->title]) : __('Late to :meeting', ['meeting' => $meeting->title])).' ('.$day->toDateString().')',
                    $day,
                    $by,
                    $rule,
                    meeting: $meeting,
                );
                $fined++;
            }
        }

        return $fined;
    }
}
