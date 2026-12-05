<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Meetings;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\PublishMinutes;
use App\Domain\Meetings\Models\Meeting;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MeetingResource;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;

#[Group('Meetings')]
final class MinutesPublicationController extends Controller
{
    #[Endpoint('Publish the minutes', 'The secretary or the chairperson publishes reviewed minutes; every member can then read them.')]
    public function __invoke(Meeting $meeting, CurrentGroup $currentGroup, PublishMinutes $publish): MeetingResource
    {
        Gate::authorize('publish', $meeting);
        $publish->handle($meeting, $currentGroup->membership());

        return new MeetingResource($meeting->refresh()->load(MeetingController::DETAIL));
    }
}
