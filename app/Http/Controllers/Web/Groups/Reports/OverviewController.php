<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reports;

use App\Domain\Reports\GroupDashboard;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /groups/{group}/overview: the officials' dashboard (SPEC §16): cash, twelve months of collections, arrears by member
 * and the loan book by days late.
 */
final class OverviewController extends Controller
{
    public function __invoke(GroupDashboard $dashboard): Response
    {
        Gate::authorize('view-reports');

        return Inertia::render('groups/overview', $dashboard->build());
    }
}
