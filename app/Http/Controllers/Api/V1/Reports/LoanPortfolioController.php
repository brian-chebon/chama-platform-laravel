<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Domain\Reports\FinancialStatements;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportPeriodRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Reports')]
final class LoanPortfolioController extends Controller
{
    #[Endpoint('Loan portfolio', 'Officials only. Principal lent out on active and defaulted loans, and PAR30 (`par30_bp`, in basis points): the share of it on loans with an installment more than 30 days overdue at the end of `as_of`.')]
    #[ResponseFromFile('docs/api/responses/reports.loan-portfolio.json')]
    public function __invoke(ReportPeriodRequest $request, FinancialStatements $statements): JsonResponse
    {
        Gate::authorize('view-reports');

        return response()->json(['data' => $statements->loanPortfolio($request->asOf())]);
    }
}
