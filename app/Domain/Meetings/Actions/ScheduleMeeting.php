<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Actions;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Events\MeetingUpdated;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Notifications\Messages\MeetingScheduled;
use App\Domain\Notifications\Notifier;
use Carbon\CarbonImmutable;

/**
 * An official puts a meeting in the calendar (SPEC §9). A meeting already held can be entered afterwards too, to mark
 * its attendance.
 */
final readonly class ScheduleMeeting
{
    public function __construct(private Notifier $notifier, private CurrentGroup $currentGroup) {}

    /**
     * @throws MeetingRefused
     */
    public function handle(Membership $by, string $title, CarbonImmutable $at, ?string $location = null, ?string $agenda = null): Meeting
    {
        MeetingPermissions::mustRun($by);
        $title = trim($title);

        if ($title === '') {
            throw MeetingRefused::titleMissing();
        }

        $meeting = Meeting::query()->create([
            'title' => $title,
            // Eloquent writes a date's wall-clock time as it is, so convert to the app's zone first.
            'scheduled_at' => $at->setTimezone(config()->string('app.timezone')),
            'location' => $this->orNull($location),
            'agenda' => $this->orNull($agenda),
            'status' => MeetingStatus::Scheduled,
            'created_by' => $by->getKey(),
        ]);

        // Members hear about meetings still to come, not ones entered afterwards.
        if ($at->isFuture()) {
            $group = $this->currentGroup->get();
            $members = Membership::query()->with('user')->active()->get()->map->user;
            $this->notifier->send($members, new MeetingScheduled(
                $group->id, $group->name, $title, $at->setTimezone($group->timezone)->format('Y-m-d H:i'), self::orNull($location),
            ));
        }

        $this->notifier->live(new MeetingUpdated($meeting));

        return $meeting;
    }

    private function orNull(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
