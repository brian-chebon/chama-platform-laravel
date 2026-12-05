<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Meetings;

use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Actions\MarkAttendance;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Models\Meeting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class MeetingAttendanceController extends MeetingStepController
{
    public function store(Request $request, Meeting $meeting, MarkAttendance $mark): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array<string, string> $marks member ID => status */
        $marks = $request->validate([
            'marks' => ['required', 'array', 'min:1', 'max:500'],
            'marks.*' => ['required', Rule::enum(AttendanceStatus::class)],
        ])['marks'];
        $members = Membership::query()->whereKey(array_keys($marks))->get()->keyBy('id');

        return $this->step($meeting, fn () => DB::transaction(function () use ($marks, $members, $meeting, $mark): void {
            foreach ($marks as $memberId => $status) {
                if ($members->has($memberId)) {
                    $mark->handle($meeting, $members->get($memberId), AttendanceStatus::from($status), $this->currentGroup->membership());
                }
            }
        }), __('Attendance saved.'));
    }
}
