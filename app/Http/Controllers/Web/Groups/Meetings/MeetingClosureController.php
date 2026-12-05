<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Meetings;

use App\Domain\Meetings\Actions\CloseMeeting;
use App\Domain\Meetings\Models\Meeting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class MeetingClosureController extends MeetingStepController
{
    public function __invoke(Meeting $meeting, CloseMeeting $close): RedirectResponse
    {
        Gate::authorize('update', $meeting);

        return $this->step(
            $meeting,
            fn (): array => $close->handle($meeting, $this->currentGroup->membership()),
            __('The meeting is closed: everyone unmarked is absent, and the fine rules are charged.'),
        );
    }
}
