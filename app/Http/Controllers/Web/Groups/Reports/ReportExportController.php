<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reports;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Reports\Enums\ReportKind;
use App\Domain\Reports\ReportRows;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportPeriodRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A statement as CSV, for a spreadsheet or the auditor (SPEC §19), at once. Excel and PDF are made in the background
 * (QueuedExportController).
 */
final class ReportExportController extends Controller
{
    public function __invoke(ReportPeriodRequest $request, string $report, ReportRows $reportRows, CurrentGroup $currentGroup): StreamedResponse
    {
        Gate::authorize('view-reports');
        $kind = ReportKind::tryFrom($report) ?? abort(404);
        $rows = $reportRows->for($kind, $request->asOf(), $request->from(), $request->to());
        $name = Str::slug($currentGroup->get()->name)."-{$report}-".($kind->isPeriod() ? $request->to() : $request->asOf())->toDateString().'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            foreach ($rows as $row) {
                fputcsv($out, $row, escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
