<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reports;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Reports\Actions\RequestExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ExportReportRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * "Excel" and "PDF" on the reports page (SPEC §19): queues the file and goes back to the page, which lists it.
 */
final class QueuedExportController extends Controller
{
    public function store(ExportReportRequest $request, RequestExport $export, CurrentGroup $currentGroup): RedirectResponse
    {
        Gate::authorize('view-reports');

        $export->handle($currentGroup->membership(), $request->report(), $request->exportFormat(), $request->asOf(), $request->from(), $request->to());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Making the file. It will appear below, and you will be told when it is ready.')]);

        return back();
    }
}
