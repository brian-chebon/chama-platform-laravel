<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Meetings;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\MarkAttendance;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MarkAttendanceRequest;
use App\Http\Resources\V1\MeetingResource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Meetings')]
final class MeetingAttendanceController extends Controller
{
    #[Endpoint('Mark attendance', 'Officials only, until the meeting is closed. All the marks are saved together or none are. The app can also send them offline as `attendance.marked` mutations.')]
    #[ResponseFromFile('docs/api/responses/meetings.attendance.json')]
    public function store(MarkAttendanceRequest $request, Meeting $meeting, CurrentGroup $currentGroup, MarkAttendance $mark): MeetingResource
    {
        Gate::authorize('update', $meeting);
        $marks = $request->marks();
        $members = Membership::query()->whereKey(array_column($marks, 'member_id'))->get()->keyBy('id');

        foreach ($marks as $i => $row) {
            if (! $members->has($row['member_id'])) {
                throw ValidationException::withMessages(["marks.{$i}.member_id" => __('Choose a member of this group.')]);
            }
        }

        DB::transaction(function () use ($marks, $members, $meeting, $currentGroup, $mark): void {
            foreach ($marks as $row) {
                $mark->handle(
                    $meeting,
                    $members->get($row['member_id']) ?? throw new \LogicException('checked above'),
                    AttendanceStatus::from($row['status']),
                    $currentGroup->membership(),
                    isset($row['arrived_at']) ? CarbonImmutable::parse($row['arrived_at']) : null,
                    $row['note'] ?? null,
                );
            }
        });

        return new MeetingResource($meeting->refresh()->load(MeetingController::DETAIL));
    }
}
