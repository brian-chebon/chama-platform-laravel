<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Groups\Actions\InviteMember;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\InviteMemberRequest;
use App\Http\Requests\Api\V1\MemberIndexRequest;
use App\Http\Resources\V1\MemberResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Members')]
final class MemberController extends Controller
{
    /**
     * GET /api/v1/groups/{group}/members?status=, ordered by member number, cursor-paginated.
     */
    #[Endpoint('List members', 'Everyone in the group in any status, ordered by member number, a page at a time. Phone numbers are shown only to officials and to the member themselves.')]
    #[QueryParam('cursor', 'string', 'The `next_cursor` from the previous page.', required: false, example: 'No-example')]
    #[ResponseFromFile('docs/api/responses/members.index.json')]
    public function index(MemberIndexRequest $request): AnonymousResourceCollection
    {
        $status = $request->status();

        $members = Membership::query()
            ->with('user')
            ->when($status, fn ($query, MembershipStatus $status) => $query->where('status', $status))
            ->orderBy('member_no')
            ->orderBy('id')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return MemberResource::collection($members);
    }

    /**
     * POST /api/v1/groups/{group}/members: an official invites someone by phone (SPEC §1). 201 with the new member,
     * whose status is "invited" until they accept.
     */
    #[Endpoint('Invite a member', 'Officials only. Adds a person by phone and texts them; they answer with the invite endpoints. Only the chairperson can invite straight into an official role (403 otherwise). Inviting someone already in the group, or a suspended member, is a 422 `domain_rule`. Someone who left is invited back under their old member number. 30 invites an hour per official.')]
    #[ResponseFromFile('docs/api/responses/members.store.json', 201)]
    #[ResponseFromFile('docs/api/responses/errors.validation.json', 422, description: 'Invalid fields, or an `email` was sent')]
    public function store(InviteMemberRequest $request, InviteMember $invite, CurrentGroup $currentGroup): JsonResponse
    {
        Gate::authorize('invite', [Membership::class, $request->role()]);

        $member = $invite->handle(
            $currentGroup->membership(),
            $request->name(),
            $request->phone(),
            $request->role(),
        );

        return new MemberResource($member->load('user'))->response()->setStatusCode(201);
    }

    /**
     * GET /api/v1/groups/{group}/members/{member}. A member of another group is a 404.
     */
    #[Endpoint('Show a member', 'One member of the group. A member of another group is a 404.')]
    #[ResponseFromFile('docs/api/responses/members.show.json')]
    #[ResponseFromFile('docs/api/responses/errors.not-found.json', 404, description: 'Not a member of this group')]
    public function show(Membership $member): MemberResource
    {
        return new MemberResource($member->load('user'));
    }
}
