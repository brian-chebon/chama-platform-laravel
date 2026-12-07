<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\GroupSummary;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\GroupResource;
use App\Http\Resources\V1\MyMembershipResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('You and your groups')]
final class GroupController extends Controller
{
    /**
     * GET /api/v1/groups: the groups the person is an active member of.
     */
    #[Endpoint('My groups', 'The groups the person is an active member of, oldest membership first.')]
    #[ResponseFromFile('docs/api/responses/groups.index.json')]
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $memberships = $user->memberships()
            ->with('group')
            ->where('status', MembershipStatus::Active)->oldest()
            ->get();

        return MyMembershipResource::collection($memberships);
    }

    /**
     * GET /api/v1/groups/{group}: the home screen summary (app SPEC §3.2). Group totals are for officials only.
     */
    #[Endpoint('Group home screen', 'The group, your membership, your balances, and where you stand on each contribution schedule, with its `next_due` date and your amount (null for per-meeting or ended schedules). Officials also get the group\'s totals and `approvals_waiting`: the requests another official made that they may decide, in all and by kind (`fine_waiver`, `issue_resolution`, `loan_approval`, `loan_write_off`, `mgr_payout`, `receipt_allocation`).')]
    #[ResponseFromFile('docs/api/responses/groups.show.json')]
    #[ResponseFromFile('docs/api/responses/errors.not-found.json', 404, description: 'Not an active member of this group')]
    public function show(CurrentGroup $currentGroup, GroupSummary $summary): JsonResponse
    {
        $summary = $summary->forActingMember();

        $data = [
            'group' => new GroupResource($currentGroup->get()),
            'my_membership' => new MyMembershipResource($currentGroup->membership()->load('group')),
            'my_balances' => $summary['my_balances'],
            'my_contributions' => $summary['my_contributions'],
        ];

        if ($summary['totals'] !== null) {
            $data['totals'] = $summary['totals'];
            // by_action is an object even when empty, so a typed client always reads a map.
            $waiting = $summary['approvals_waiting'] ?? ['total' => 0, 'by_action' => []];
            $data['approvals_waiting'] = ['total' => $waiting['total'], 'by_action' => (object) $waiting['by_action']];
        }

        return response()->json(['data' => $data]);
    }
}
