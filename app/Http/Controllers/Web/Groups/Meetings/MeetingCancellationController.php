<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Meetings;

use App\Domain\Meetings\Actions\CancelMeeting;
use App\Domain\Meetings\Models\Meeting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class MeetingCancellationController extends MeetingStepController
{
    public function __invoke(Request $request, Meeting $meeting, CancelMeeting $cancel): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;

        return $this->step($meeting, fn (): Meeting => $cancel->handle($meeting, $this->currentGroup->membership(), $reason), __('The meeting is cancelled.'));
    }
}
