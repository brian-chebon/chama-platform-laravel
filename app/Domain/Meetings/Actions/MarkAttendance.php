<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Actions;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Events\MeetingUpdated;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendance;
use App\Domain\Notifications\Notifier;
use App\Domain\Sync\SyncLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * An official marks a member present, late, absent or with an apology (SPEC §9), on the web or offline in the app.
 * Marking again replaces the mark: the last writer wins (SPEC §14). Once the meeting is closed, marks are final.
 */
final readonly class MarkAttendance
{
    public function __construct(private CurrentGroup $currentGroup, private Notifier $notifier) {}

    /**
     * @throws MeetingRefused
     */
    public function handle(
        Meeting $meeting,
        Membership $member,
        AttendanceStatus $status,
        Membership $by,
        ?CarbonImmutable $arrivedAt = null,
        ?string $note = null,
    ): MeetingAttendance {
        MeetingPermissions::mustRun($by);

        return DB::transaction(function () use ($meeting, $member, $status, $by, $arrivedAt, $note): MeetingAttendance {
            // Read under a lock, so a mark can't slip in while another official closes the meeting.
            $locked = Meeting::query()->lockForUpdate()->whereKey($meeting->getKey())->firstOrFail();

            if (! $locked->isScheduled()) {
                throw MeetingRefused::notScheduled();
            }

            $meetingDay = CarbonImmutable::instance($locked->scheduled_at)->setTimezone($this->currentGroup->get()->timezone)->toDateString();
            $joined = $member->joined_at?->toDateString();

            if (! in_array($member->status, [MembershipStatus::Active, MembershipStatus::Suspended], true) || ($joined !== null && $joined > $meetingDay)) {
                throw MeetingRefused::notAMember($member->member_no);
            }

            if ($arrivedAt instanceof CarbonImmutable && ! in_array($status, [AttendanceStatus::Present, AttendanceStatus::Late], true)) {
                throw MeetingRefused::arrivalWithoutAttending();
            }

            $note = trim((string) $note);
            // The app pulls meetings, not marks: logging the meeting puts it, with its marks, in the next pull.
            resolve(SyncLog::class)->record($locked);

            $mark = MeetingAttendance::query()->updateOrCreate(
                ['meeting_id' => $locked->getKey(), 'member_id' => $member->getKey()],
                [
                    'status' => $status,
                    'arrived_at' => $arrivedAt?->setTimezone(config()->string('app.timezone')),
                    'note' => $note === '' ? null : $note,
                    'marked_by' => $by->getKey(),
                ],
            );
            // Counted after the mark is written, inside the transaction; sent once it commits.
            $this->notifier->live(new MeetingUpdated($locked));

            return $mark;
        });
    }
}
