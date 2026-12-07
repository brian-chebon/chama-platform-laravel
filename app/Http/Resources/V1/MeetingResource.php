<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\LiveBoard;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A meeting (SPEC §9, §13): what, when and where, the attendance counts and the reader's own mark, the live board on
 * the day ({@see LiveBoard}), and the minutes once published. Officials also get every member's mark and the minutes at
 * any stage, which the app needs to mark attendance and edit the draft offline.
 *
 * @mixin Meeting
 */
final class MeetingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $current = resolve(CurrentGroup::class);
        $me = $current->hasMembership() ? $current->membership() : null;
        $official = $me?->isOfficial() ?? false;
        $marks = $this->relationLoaded('attendance') ? $this->attendance : $this->attendance()->with('member.user')->get();
        $minutes = $this->relationLoaded('minutes') ? $this->minutes : $this->minutes()->first();
        $mine = $me === null ? null : $marks->firstWhere('member_id', $me->getKey());

        return [
            'id' => $this->id,
            'title' => $this->title,
            'scheduled_at' => $this->scheduled_at->toIso8601String(),
            'location' => $this->location,
            'agenda' => $this->agenda,
            'status' => $this->status->value,
            'closed_at' => $this->closed_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'counts' => collect(AttendanceStatus::cases())
                ->mapWithKeys(fn (AttendanceStatus $s): array => [$s->value => $marks->where('status', $s)->count()])
                ->all(),
            'my_attendance' => $mine?->status->value,
            'live' => resolve(LiveBoard::class)->for($this->resource),
            'attendance' => $this->when($official, fn (): array => $marks
                ->sortBy(fn (MeetingAttendance $m): string => $m->member->member_no)
                ->map(fn (MeetingAttendance $m): array => [
                    'member' => ['id' => $m->member_id, 'member_no' => $m->member->member_no, 'name' => $m->member->user->name],
                    'status' => $m->status->value,
                    'arrived_at' => $m->arrived_at?->toIso8601String(),
                    'note' => $m->note,
                ])->values()->all()),
            'minutes' => $minutes !== null && ($official || $minutes->isPublished()) ? [
                'status' => $minutes->status->value,
                'body' => $minutes->body,
                'resolutions' => $minutes->resolutions ?? [],
                'published_at' => $minutes->published_at?->toIso8601String(),
            ] : null,
        ];
    }
}
