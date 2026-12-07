<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Approvals\ApprovalInbox;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /groups/{group}/approvals: every request waiting for a second official, each linked to the page where it is decided
 * (SPEC §1, §16).
 */
final class ApprovalInboxController extends Controller
{
    public function __invoke(ApprovalInbox $inbox, CurrentGroup $currentGroup): Response
    {
        Gate::authorize('view-approvals');

        return Inertia::render('groups/approvals', $inbox->for($currentGroup->membership()));
    }
}
