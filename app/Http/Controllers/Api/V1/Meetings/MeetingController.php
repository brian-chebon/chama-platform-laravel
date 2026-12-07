<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Meetings;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MeetingIndexRequest;
use App\Http\Requests\Api\V1\StoreMeetingRequest;
use App\Http\Resources\V1\MeetingResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * Meetings (SPEC §9, §13): every member sees them; officials schedule them.
 */
#[Group('Meetings')]
final class MeetingController extends Controller
{
    /** What MeetingResource reads, loaded at once. */
    public const array DETAIL = ['minutes', 'attendance.member.user'];

    #[Endpoint('List meetings', 'Each with the attendance counts, your own mark and, once published, the minutes. Officials also get every member\'s mark and the minutes at any stage.')]
    #[ResponseFromFile('docs/api/responses/meetings.index.json')]
    public function index(MeetingIndexRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Meeting::class);

        $meetings = Meeting::query()
            ->with(self::DETAIL)
            ->when($request->period() === 'upcoming', fn ($q) => $q->where('status', MeetingStatus::Scheduled)->where('scheduled_at', '>=', now()->subDay())->oldest('scheduled_at'))
            ->when($request->period() === 'past', fn ($q) => $q->where('scheduled_at', '<', now())->latest('scheduled_at'))
            ->when($request->period() === null, fn ($q) => $q->latest('scheduled_at'))
            ->orderBy('id')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return MeetingResource::collection($meetings);
    }

    #[Endpoint('Schedule a meeting', 'Officials only. A meeting already held can be entered afterwards, to mark its attendance.')]
    #[ResponseFromFile('docs/api/responses/meetings.store.json', 201)]
    public function store(StoreMeetingRequest $request, CurrentGroup $currentGroup, ScheduleMeeting $schedule): JsonResponse
    {
        Gate::authorize('create', Meeting::class);

        $meeting = $schedule->handle(
            $currentGroup->membership(),
            $request->string('title')->toString(),
            $request->scheduledAt(),
            $request->input('location'),
            $request->input('agenda'),
        );

        return new MeetingResource($meeting->load(self::DETAIL))->response()->setStatusCode(201);
    }

    #[Endpoint('Show a meeting', 'On the meeting day, while the meeting is open, `live` holds the live board: how many active members there are, and the money counted that day and in how many payments. It is null on any other day.')]
    #[ResponseFromFile('docs/api/responses/meetings.show.json')]
    public function show(Meeting $meeting): MeetingResource
    {
        Gate::authorize('view', $meeting);

        return new MeetingResource($meeting->load(self::DETAIL));
    }
}
