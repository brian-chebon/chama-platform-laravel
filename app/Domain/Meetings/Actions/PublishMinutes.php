<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Actions;

use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Enums\MinutesStatus;
use App\Domain\Meetings\Events\MeetingUpdated;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingMinutes;
use App\Domain\Notifications\Notifier;
use App\Domain\Sync\SyncLog;

/**
 * The secretary (or the chairperson) publishes reviewed minutes: from now on every member can read them (SPEC §9).
 */
final readonly class PublishMinutes
{
    public function __construct(private Notifier $notifier) {}

    /**
     * @throws MeetingRefused
     */
    public function handle(Meeting $meeting, Membership $by): MeetingMinutes
    {
        MeetingPermissions::mustPublish($by);
        $minutes = MeetingMinutes::query()->where('meeting_id', $meeting->getKey())->first();

        if (! $minutes instanceof MeetingMinutes || $minutes->status !== MinutesStatus::Reviewed) {
            throw $minutes?->isPublished() ? MeetingRefused::minutesPublished() : MeetingRefused::minutesNotReady('reviewed');
        }

        $minutes->forceFill(['status' => MinutesStatus::Published, 'published_by' => $by->getKey(), 'published_at' => now()])->save();

        resolve(SyncLog::class)->record($meeting);
        // Members can read the minutes now.
        $this->notifier->live(new MeetingUpdated($meeting));

        return $minutes;
    }
}
