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

final class MemberController extends Controller
{
    /**
     * GET /api/v1/groups/{group}/members?status=, ordered by member number, cursor-paginated.
     */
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
    public function show(Membership $member): MemberResource
    {
        return new MemberResource($member->load('user'));
    }
}
