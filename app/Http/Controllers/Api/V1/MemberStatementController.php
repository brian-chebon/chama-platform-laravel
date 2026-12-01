<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Statements\MemberStatement;
use App\Domain\Statements\StatementPdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StatementRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response as DocResponse;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * GET /api/v1/groups/{group}/members/{member}/statement?from=&to=&format=: one member's statement as JSON or a PDF
 * (SPEC §6, §13).
 */
#[Group('Members')]
final class MemberStatementController extends Controller
{
    #[Endpoint('A member\'s statement', 'Every movement on the member\'s savings, loans, fines and merry-go-round accounts in the period, with opening and closing balances. Members can read their own; officials can read anyone\'s, and anyone else gets a 403. With `format=pdf` the answer is a PDF file to download instead.')]
    #[ResponseFromFile('docs/api/responses/members.statement.json')]
    #[DocResponse('<the PDF file>', 200, 'With format=pdf: application/pdf, as an attachment named statement-<member no>-<from>-<to>.pdf')]
    public function __invoke(
        StatementRequest $request,
        Membership $member,
        CurrentGroup $currentGroup,
        MemberStatement $statements,
        StatementPdf $pdf,
    ): JsonResponse|Response {
        Gate::authorize('viewStatement', $member);

        $group = $currentGroup->get();
        [$from, $to] = $request->period($group->timezone);
        $statement = $statements->build($member, $from, $to);

        if ($request->wantsPdf()) {
            /** @var User $user */
            $user = $request->user();

            return $pdf->download($statement, $group, $user->locale);
        }

        return response()->json(['data' => $statement]);
    }
}
