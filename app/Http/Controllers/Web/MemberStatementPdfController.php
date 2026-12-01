<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Statements\MemberStatement;
use App\Domain\Statements\StatementPdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StatementRequest;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * GET /groups/{group}/members/{member}/statement.pdf?from=&to=: "Download statement" in the web app (SPEC §6).
 *
 * The same statement and rules as the API: members get their own, officials anyone's in the group. The web app signs
 * in with a session, so it can't use the token-only API route.
 */
final class MemberStatementPdfController extends Controller
{
    public function __invoke(
        StatementRequest $request,
        Membership $member,
        CurrentGroup $currentGroup,
        MemberStatement $statements,
        StatementPdf $pdf,
    ): Response {
        Gate::authorize('viewStatement', $member);

        $group = $currentGroup->get();
        [$from, $to] = $request->period($group->timezone);

        /** @var User $user */
        $user = $request->user();

        return $pdf->download($statements->build($member, $from, $to), $group, $user->locale);
    }
}
