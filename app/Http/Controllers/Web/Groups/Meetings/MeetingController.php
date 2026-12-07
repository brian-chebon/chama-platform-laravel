<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Meetings;

use App\Domain\Ai\AiBudget;
use App\Domain\Ai\Models\MinutesSummary;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Shared\DomainRuleViolation;
use App\Http\Controllers\Api\V1\Meetings\MeetingController as ApiMeetingController;
use App\Http\Resources\V1\MeetingResource;
use App\Http\Resources\V1\MinutesSummaryResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The meetings pages (SPEC §9, §16): upcoming and past meetings for everyone, scheduling for officials, and each
 * meeting's attendance and minutes. On the day, a meeting still open has a live board (SPEC §9 live mode, §15).
 */
final class MeetingController extends MeetingStepController
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Meeting::class);
        $me = $this->currentGroup->membership();
        $all = Meeting::query()->with(ApiMeetingController::DETAIL)->latest('scheduled_at')->limit(60)->get();
        $upcoming = $all->filter(fn (Meeting $m): bool => $m->status === MeetingStatus::Scheduled && $m->scheduled_at->gte(now()->subDay()))->sortBy('scheduled_at');

        return Inertia::render('groups/meetings', [
            'upcoming' => MeetingResource::collection($upcoming->values())->resolve(),
            'past' => MeetingResource::collection($all->diff($upcoming)->values())->resolve(),
            'canSchedule' => MeetingPermissions::canRun($me),
            'timezone' => $this->currentGroup->get()->timezone,
        ]);
    }

    public function show(Meeting $meeting): Response
    {
        Gate::authorize('view', $meeting);
        $me = $this->currentGroup->membership();

        return Inertia::render('groups/meeting', [
            'meeting' => new MeetingResource($meeting->load(ApiMeetingController::DETAIL))->resolve(),
            'members' => MeetingPermissions::canRun($me)
                ? Membership::query()->with('user')->whereIn('status', [MembershipStatus::Active, MembershipStatus::Suspended])->orderBy('member_no')->get()
                    ->map(fn (Membership $m): array => ['id' => $m->id, 'member_no' => $m->member_no, 'name' => $m->user->name])->values()
                : [],
            'me' => ['canRun' => MeetingPermissions::canRun($me), 'canPublish' => MeetingPermissions::canPublish($me)],
            'started' => $meeting->scheduled_at->isPast(),
            'timezone' => $this->currentGroup->get()->timezone,
            'ai' => fn (): ?array => $this->aiSummary($meeting, $me),
        ]);
    }

    /**
     * For officials: whether the group has AI, what is left this month, and the meeting's summary if one was asked
     * for (SPEC §20b). Members never see it.
     *
     * @return array{enabled: bool, remaining: int, cap: int, summary: array<string, mixed>|null}|null
     */
    private function aiSummary(Meeting $meeting, Membership $me): ?array
    {
        if (! MeetingPermissions::canRun($me)) {
            return null;
        }

        $group = $this->currentGroup->get();
        $budget = resolve(AiBudget::class);
        $summary = MinutesSummary::query()->where('meeting_id', $meeting->getKey())->first();

        return [
            'enabled' => $budget->enabled($group),
            'remaining' => $budget->remaining($group),
            'cap' => $budget->cap(),
            'summary' => $summary instanceof MinutesSummary ? new MinutesSummaryResource($summary)->resolve() : null,
        ];
    }

    public function store(Request $request, ScheduleMeeting $schedule): RedirectResponse
    {
        Gate::authorize('create', Meeting::class);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'scheduled_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'location' => ['nullable', 'string', 'max:120'],
            'agenda' => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $meeting = $schedule->handle(
                $this->currentGroup->membership(),
                $data['title'],
                CarbonImmutable::parse($data['scheduled_at'], $this->currentGroup->get()->timezone),
                $data['location'] ?? null,
                $data['agenda'] ?? null,
            );
        } catch (DomainRuleViolation $e) {
            throw ValidationException::withMessages(['meeting' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The meeting is in the calendar.')]);

        return to_route('groups.meetings.show', ['group' => $this->currentGroup->get()->id, 'meeting' => $meeting->id]);
    }
}
