<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Meetings;

use App\Domain\Ai\Actions\RequestMinutesSummary;
use App\Domain\Ai\Models\MinutesSummary;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Models\Meeting;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MinutesSummaryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Meetings')]
final class MinutesSummaryController extends Controller
{
    #[Endpoint('The AI summary of the minutes', <<<'TXT'
        Officials only. The latest summary of this meeting's notes: `queued`, `ready`, `refused` (the AI declined) or
        `failed` (with the reason in `problem`). `stale` is true when the notes changed after it was made.
        TXT)]
    #[ResponseFromFile('docs/api/responses/meetings.minutes.summary.json')]
    #[Response(['message' => 'No summary has been asked for.'], 404)]
    public function show(Meeting $meeting): MinutesSummaryResource
    {
        Gate::authorize('update', $meeting);

        return new MinutesSummaryResource(MinutesSummary::query()->where('meeting_id', $meeting->getKey())->firstOrFail());
    }

    #[Endpoint('Ask for an AI summary of the minutes', <<<'TXT'
        Officials only, while the minutes are unpublished and the group has AI turned on (SPEC §20b). The summary is
        made in the background from the saved notes: decisions, action items with owners and the amounts mentioned, in
        English and Kiswahili. Poll `GET`, or listen for `MinutesSummaryReady` on your own channel. Asking again about
        the same notes returns the summary already made or on its way. It is never published by itself: copy
        `as_minutes` into the minutes, edit them, and the secretary reviews them as usual.
        TXT)]
    #[ResponseFromFile('docs/api/responses/meetings.minutes.summary.store.json', 202)]
    #[Response(['message' => "This group has used this month's AI allowance. It renews on the 1st."], 422)]
    public function store(Meeting $meeting, CurrentGroup $currentGroup, RequestMinutesSummary $request): JsonResponse
    {
        Gate::authorize('update', $meeting);

        return new MinutesSummaryResource($request->handle($meeting, $currentGroup->membership()))
            ->response()
            ->setStatusCode(202);
    }
}
