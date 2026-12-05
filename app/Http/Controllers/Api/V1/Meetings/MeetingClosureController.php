<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Meetings;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\CloseMeeting;
use App\Domain\Meetings\Models\Meeting;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MeetingResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Meetings')]
final class MeetingClosureController extends Controller
{
    #[Endpoint('Close a meeting', 'Officials only, once it has started. Members with no mark become absent, the group\'s absence and late-arrival fine rules are charged (apologies never are), and attendance becomes final. `meta` says how many were marked absent and fined.')]
    #[ResponseFromFile('docs/api/responses/meetings.close.json')]
    public function __invoke(Meeting $meeting, CurrentGroup $currentGroup, CloseMeeting $close): JsonResponse
    {
        Gate::authorize('update', $meeting);
        $closed = $close->handle($meeting, $currentGroup->membership());

        return new MeetingResource($closed['meeting']->load(MeetingController::DETAIL))
            ->additional(['meta' => ['marked_absent' => $closed['marked_absent'], 'fines' => $closed['fines']]])
            ->response();
    }
}
