<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Meetings;

use App\Domain\Meetings\Actions\ReviewMinutes;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingMinutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class MinutesReviewController extends MeetingStepController
{
    public function __invoke(Meeting $meeting, ReviewMinutes $review): RedirectResponse
    {
        Gate::authorize('publish', $meeting);

        return $this->step($meeting, fn (): MeetingMinutes => $review->handle($meeting, $this->currentGroup->membership()), __('The minutes are reviewed.'));
    }
}
