<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Groups\Models\Membership;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MemberResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class MemberController extends Controller
{
    /**
     * GET /api/v1/groups/{group}/members, ordered by member number, cursor-paginated.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min(100, $request->integer('per_page', 50)));

        $members = Membership::query()
            ->with('user')
            ->orderBy('member_no')
            ->orderBy('id')
            ->cursorPaginate($perPage)
            ->withQueryString();

        return MemberResource::collection($members);
    }

    /**
     * GET /api/v1/groups/{group}/members/{member}. A member of another group is a 404.
     */
    public function show(Membership $member): MemberResource
    {
        return new MemberResource($member->load('user'));
    }
}
