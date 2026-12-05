<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Meetings;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\CancelMeeting;
use App\Domain\Meetings\Models\Meeting;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MeetingResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;

#[Group('Meetings')]
final class MeetingCancellationController extends Controller
{
    #[Endpoint('Cancel a meeting', 'Officials only, before it is closed. Nobody is fined for it.')]
    #[BodyParam('reason', 'string', 'Why, for the members.', required: false, example: 'Postponed to next week: the hall is booked.')]
    public function __invoke(Request $request, Meeting $meeting, CurrentGroup $currentGroup, CancelMeeting $cancel): MeetingResource
    {
        Gate::authorize('update', $meeting);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;

        return new MeetingResource($cancel->handle($meeting, $currentGroup->membership(), $reason)->load(MeetingController::DETAIL));
    }
}
