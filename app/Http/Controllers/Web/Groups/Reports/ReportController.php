<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reports;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Reports\FinancialStatements;
use App\Domain\Reports\Models\ReportExport;
use App\Http\Controllers\Api\V1\Reports\ExportController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportPeriodRequest;
use App\Http\Resources\V1\ReportExportResource;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The reports page (SPEC §16, §19): the four statements for the dates asked, for officials, and their own exports.
 */
final class ReportController extends Controller
{
    public function index(ReportPeriodRequest $request, FinancialStatements $statements, CurrentGroup $currentGroup): Response
    {
        Gate::authorize('view-reports');
        $asOf = $request->asOf();

        return Inertia::render('groups/reports', [
            'trialBalance' => $statements->trialBalance($asOf),
            'incomeStatement' => $statements->incomeStatement($request->from(), $request->to()),
            'balanceSheet' => $statements->balanceSheet($asOf),
            'loanPortfolio' => $statements->loanPortfolio($asOf),
            // The official's own recent exports; reloaded while one is still being made.
            'exports' => fn () => ReportExportResource::collection(ReportExport::query()
                ->where('membership_id', $currentGroup->membership()->getKey())
                ->latest()->latest('id')->limit(ExportController::RECENT)->get())->resolve(),
        ]);
    }
}
