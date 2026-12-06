<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Actions;

use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Events\MeetingUpdated;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Notifications\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * An official calls off a meeting that hasn't been closed. Its attendance marks stay, but nobody is fined.
 */
final readonly class CancelMeeting
{
    public function __construct(private Notifier $notifier) {}

    /**
     * @throws MeetingRefused
     */
    public function handle(Meeting $meeting, Membership $by, ?string $reason = null): Meeting
    {
        MeetingPermissions::mustRun($by);

        return DB::transaction(function () use ($meeting, $reason): Meeting {
            $locked = Meeting::query()->lockForUpdate()->whereKey($meeting->getKey())->firstOrFail();

            if (! $locked->isScheduled()) {
                throw MeetingRefused::notScheduled();
            }

            $reason = trim((string) $reason);
            $locked->forceFill(['status' => MeetingStatus::Cancelled, 'cancel_reason' => $reason === '' ? null : $reason])->save();
            $this->notifier->live(new MeetingUpdated($locked));

            return $locked;
        });
    }
}
