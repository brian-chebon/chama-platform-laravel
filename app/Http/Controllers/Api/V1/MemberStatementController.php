<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Statements\MemberStatement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StatementRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * GET /api/v1/groups/{group}/members/{member}/statement?from=&to=: one member's statement (SPEC §6, §13).
 */
final class MemberStatementController extends Controller
{
    public function __invoke(
        StatementRequest $request,
        Membership $member,
        CurrentGroup $currentGroup,
        MemberStatement $statements,
    ): JsonResponse {
        Gate::authorize('viewStatement', $member);

        $timezone = $currentGroup->get()->timezone;

        return response()->json([
            'data' => $statements->build($member, $request->from($timezone), $request->to($timezone)),
        ]);
    }
}
