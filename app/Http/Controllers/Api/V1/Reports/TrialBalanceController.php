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
final class TrialBalanceController extends Controller
{
    #[Endpoint('Trial balance', 'Officials only. Each account\'s net debit or credit at the end of `as_of`; the two totals are equal.')]
    #[ResponseFromFile('docs/api/responses/reports.trial-balance.json')]
    public function __invoke(ReportPeriodRequest $request, FinancialStatements $statements): JsonResponse
    {
        Gate::authorize('view-reports');

        return response()->json(['data' => $statements->trialBalance($request->asOf())]);
    }
}
