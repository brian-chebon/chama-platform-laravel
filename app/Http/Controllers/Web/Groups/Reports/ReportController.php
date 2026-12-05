<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reports;

use App\Domain\Reports\FinancialStatements;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportPeriodRequest;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The reports page (SPEC §16, §19): the four statements for the dates asked, for officials.
 */
final class ReportController extends Controller
{
    public function index(ReportPeriodRequest $request, FinancialStatements $statements): Response
    {
        Gate::authorize('view-reports');
        $asOf = $request->asOf();

        return Inertia::render('groups/reports', [
            'trialBalance' => $statements->trialBalance($asOf),
            'incomeStatement' => $statements->incomeStatement($request->from(), $request->to()),
            'balanceSheet' => $statements->balanceSheet($asOf),
            'loanPortfolio' => $statements->loanPortfolio($asOf),
        ]);
    }
}
