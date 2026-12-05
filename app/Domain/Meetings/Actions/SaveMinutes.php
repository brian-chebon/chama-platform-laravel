<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Actions;

use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Enums\MinutesStatus;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingMinutes;
use App\Domain\Sync\SyncLog;

/**
 * An official writes or edits a meeting's minutes and resolutions (SPEC §9), on the web or offline in the app. Any
 * edit makes them a draft again, so what is published is always what was reviewed. Published minutes are final.
 */
final readonly class SaveMinutes
{
    public const int MAX_RESOLUTIONS = 50;

    /**
     * @param  list<string>  $resolutions
     *
     * @throws MeetingRefused
     */
    public function handle(Meeting $meeting, Membership $by, string $body, array $resolutions = []): MeetingMinutes
    {
        MeetingPermissions::mustRun($by);

        // The stored status, not the one on the object passed in, which may be older.
        if (Meeting::query()->whereKey($meeting->getKey())->value('status') === MeetingStatus::Cancelled) {
            throw MeetingRefused::cancelled();
        }

        $body = trim($body);

        if ($body === '') {
            throw MeetingRefused::minutesEmpty();
        }

        $existing = MeetingMinutes::query()->where('meeting_id', $meeting->getKey())->first();

        if ($existing?->isPublished()) {
            throw MeetingRefused::minutesPublished();
        }

        $resolutions = array_values(array_filter(array_map(trim(...), $resolutions), fn (string $r): bool => $r !== ''));
        resolve(SyncLog::class)->record($meeting);

        return MeetingMinutes::query()->updateOrCreate(['meeting_id' => $meeting->getKey()], [
            'body' => $body,
            'resolutions' => array_slice($resolutions, 0, self::MAX_RESOLUTIONS),
            'status' => MinutesStatus::Draft,
            'drafted_by' => $by->getKey(),
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);
    }
}
