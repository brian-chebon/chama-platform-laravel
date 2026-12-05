<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Meetings;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\ReviewMinutes;
use App\Domain\Meetings\Models\Meeting;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MeetingResource;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;

#[Group('Meetings')]
final class MinutesReviewController extends Controller
{
    #[Endpoint('Review the minutes', 'The secretary or the chairperson marks the draft reviewed.')]
    public function __invoke(Meeting $meeting, CurrentGroup $currentGroup, ReviewMinutes $review): MeetingResource
    {
        Gate::authorize('publish', $meeting);
        $review->handle($meeting, $currentGroup->membership());

        return new MeetingResource($meeting->refresh()->load(MeetingController::DETAIL));
    }
}
