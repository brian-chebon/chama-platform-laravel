<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Ai\Models\MemberNote;
use App\Domain\Groups\GroupSummary;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\GroupResource;
use App\Http\Resources\V1\MyMembershipResource;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /groups/{group}: the group's home page, with the same numbers as the app's home screen (GroupSummary), and the
 * member's latest monthly note (SPEC §20c).
 */
final class GroupHomeController extends Controller
{
    public function __invoke(CurrentGroup $currentGroup, GroupSummary $summary): Response
    {
        return Inertia::render('groups/show', [
            'group' => new GroupResource($currentGroup->get())->resolve(),
            'membership' => new MyMembershipResource($currentGroup->membership())->resolve(),
            ...$summary->forActingMember(),
            'my_note' => $this->latestNote($currentGroup),
        ]);
    }

    /**
     * @return array{month: string, month_name: string, note: string, facts: list<string>}|null
     */
    private function latestNote(CurrentGroup $currentGroup): ?array
    {
        $note = MemberNote::query()
            ->where('membership_id', $currentGroup->membership()->getKey())
            ->where('status', SummaryStatus::Ready)
            ->orderByDesc('month')
            ->first();

        if (! $note instanceof MemberNote || $note->note === null) {
            return null;
        }

        return [
            'month' => $note->month,
            'month_name' => MemberNote::monthName($note->month, app()->getLocale()),
            'note' => $note->note,
            'facts' => $note->facts,
        ];
    }
}
