<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loans;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Actions\RequestLoanApproval;
use App\Domain\Loans\Models\Loan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RecommendLoanRequest;
use App\Http\Resources\V1\LoanResource;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Loans')]
final class LoanRecommendationController extends Controller
{
    #[Endpoint('Recommend a loan', 'Officials, online only: the first of the two officials asks for approval of a submitted loan. A different official decides. The borrower can\'t take part.')]
    #[ResponseFromFile('docs/api/responses/loans.recommend.json')]
    public function __invoke(RecommendLoanRequest $request, Loan $loan, CurrentGroup $currentGroup, RequestLoanApproval $recommend): LoanResource
    {
        Gate::authorize('decide', $loan);

        $recommend->handle($loan, $currentGroup->membership(), $request->string('reason')->toString());

        return new LoanResource($loan->refresh()->load(LoanController::DETAIL));
    }
}
