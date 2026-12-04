<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loans;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\LoanEligibility;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Loans\Schedule\ScheduleRow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoanQuoteRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Loans')]
final class LoanQuoteController extends Controller
{
    #[Endpoint('Check a loan before applying', 'The schedule, the fee, what you would receive and your limit, with anything that stands in the way (`eligible` false and `problems` in words). Guarantors are checked on submission, not here. Nothing is saved.')]
    #[ResponseFromFile('docs/api/responses/loan-products.quote.json')]
    public function __invoke(LoanQuoteRequest $request, LoanProduct $product, CurrentGroup $currentGroup, LoanEligibility $eligibility): JsonResponse
    {
        Gate::authorize('viewAny', LoanProduct::class);

        $quote = $eligibility->quote(
            $product,
            $currentGroup->membership(),
            $request->principal(),
            CarbonImmutable::now($currentGroup->get()->timezone)->startOfDay(),
        );

        return response()->json(['data' => [
            'product' => ['id' => $product->id, 'name' => $product->name],
            'principal' => $quote->schedule->principal,
            'fee' => $quote->fee,
            'net_disbursement' => $quote->net(),
            'free_savings' => $quote->freeSavings,
            'owed_on_other_loans' => $quote->owedOnOtherLoans,
            'limit' => $quote->limit,
            'eligible' => $quote->eligible(),
            'problems' => $quote->problems,
            'schedule' => [
                'installment' => $quote->schedule->installment,
                'total_interest' => $quote->schedule->totalInterest(),
                'total_payable' => $quote->schedule->totalPayable(),
                'rows' => array_map(fn (ScheduleRow $row): array => $row->toArray(), $quote->schedule->rows),
            ],
        ]]);
    }
}
