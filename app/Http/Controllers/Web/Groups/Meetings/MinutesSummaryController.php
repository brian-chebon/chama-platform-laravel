<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Meetings;

use App\Domain\Ai\Actions\RequestMinutesSummary;
use App\Domain\Ai\Models\MinutesSummary;
use App\Domain\Meetings\Models\Meeting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * "Summarise with AI" on the meeting page (SPEC §20b): the summary is made in the background, and the page reloads
 * it when MinutesSummaryReady arrives.
 */
final class MinutesSummaryController extends MeetingStepController
{
    public function __invoke(Meeting $meeting, RequestMinutesSummary $request): RedirectResponse
    {
        Gate::authorize('update', $meeting);

        return $this->step(
            $meeting,
            fn (): MinutesSummary => $request->handle($meeting, $this->currentGroup->membership()),
            __('The summary is being made. It appears here when it is ready.'),
        );
    }
}
