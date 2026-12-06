<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Events;

use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendance;
use App\Domain\Realtime\LiveEvent;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * A meeting changed (SPEC §9, §15): scheduled, a mark, closed, cancelled, minutes saved or published. The live board
 * shows the counts at once; the attendance list itself stays with the officials (MeetingResource).
 */
final class MeetingUpdated extends LiveEvent
{
    public readonly string $meetingId;

    public readonly string $groupId;

    public readonly string $status;

    /** @var array<string, int> */
    public readonly array $counts;

    public function __construct(Meeting $meeting)
    {
        $this->meetingId = $meeting->id;
        $this->groupId = $meeting->group_id;
        $this->status = $meeting->status->value;
        $marks = MeetingAttendance::query()->where('meeting_id', $meeting->id)->pluck('status');
        $this->counts = collect(AttendanceStatus::cases())
            ->mapWithKeys(fn (AttendanceStatus $s): array => [$s->value => $marks->filter(fn (AttendanceStatus $m): bool => $m === $s)->count()])
            ->all();
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("group.{$this->groupId}")];
    }

    /**
     * @return array{meeting_id: string, status: string, counts: array<string, int>}
     */
    public function broadcastWith(): array
    {
        return ['meeting_id' => $this->meetingId, 'status' => $this->status, 'counts' => $this->counts];
    }
}
