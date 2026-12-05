<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Meetings;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\SaveMinutes;
use App\Domain\Meetings\Models\Meeting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveMinutesRequest;
use App\Http\Resources\V1\MeetingResource;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Meetings')]
final class MeetingMinutesController extends Controller
{
    #[Endpoint('Save the minutes', 'Officials only. Saving makes them a draft again, until the secretary reviews and publishes them; published minutes can\'t change. The app can also send drafts offline as `minutes.draft_saved` mutations.')]
    #[ResponseFromFile('docs/api/responses/meetings.minutes.json')]
    public function update(SaveMinutesRequest $request, Meeting $meeting, CurrentGroup $currentGroup, SaveMinutes $save): MeetingResource
    {
        Gate::authorize('update', $meeting);
        $save->handle($meeting, $currentGroup->membership(), $request->string('body')->toString(), $request->resolutions());

        return new MeetingResource($meeting->refresh()->load(MeetingController::DETAIL));
    }
}
