<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loans;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Actions\RespondToGuarantee;
use App\Domain\Loans\Models\Loan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoanDecisionRequest;
use App\Http\Resources\V1\LoanResource;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Loans')]
final class LoanGuaranteeController extends Controller
{
    #[Endpoint('Answer a guarantor request', 'Accept (`approve: true`) or decline a loan you were named on, while it is a draft. Accepting needs that much free savings, which is locked while the loan is open.')]
    #[ResponseFromFile('docs/api/responses/loans.guarantee.json')]
    public function __invoke(LoanDecisionRequest $request, Loan $loan, CurrentGroup $currentGroup, RespondToGuarantee $respond): LoanResource
    {
        abort_unless(Gate::allows('view', $loan), 404);
        Gate::authorize('guarantee', $loan);

        $respond->handle($loan, $currentGroup->membership(), $request->approves());

        return new LoanResource($loan->refresh()->load(LoanController::DETAIL));
    }
}
