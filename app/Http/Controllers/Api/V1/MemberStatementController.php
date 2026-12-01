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
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * GET /api/v1/groups/{group}/members/{member}/statement?from=&to=: one member's statement (SPEC §6, §13).
 */
#[Group('Members')]
final class MemberStatementController extends Controller
{
    #[Endpoint('A member\'s statement', 'Every movement on the member\'s savings, loans, fines and merry-go-round accounts in the period, with opening and closing balances. Members can read their own; officials can read anyone\'s, and anyone else gets a 403.')]
    #[ResponseFromFile('docs/api/responses/members.statement.json')]
    public function __invoke(
        StatementRequest $request,
        Membership $member,
        CurrentGroup $currentGroup,
        MemberStatement $statements,
    ): JsonResponse {
        Gate::authorize('viewStatement', $member);

        [$from, $to] = $request->period($currentGroup->get()->timezone);

        return response()->json([
            'data' => $statements->build($member, $from, $to),
        ]);
    }
}
