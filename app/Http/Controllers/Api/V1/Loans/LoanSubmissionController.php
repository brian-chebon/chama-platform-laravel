<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loans;

use App\Domain\Loans\Actions\SubmitLoan;
use App\Domain\Loans\Models\Loan;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LoanResource;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Loans')]
final class LoanSubmissionController extends Controller
{
    #[Endpoint('Submit a loan', 'Sends a draft for a decision once every guarantor has answered. 422 `domain_rule` lists whatever stands in the way.')]
    #[ResponseFromFile('docs/api/responses/loans.submit.json')]
    public function __invoke(Loan $loan, SubmitLoan $action): LoanResource
    {
        abort_unless(Gate::allows('view', $loan), 404);
        Gate::authorize('update', $loan);

        $action->handle($loan);

        return new LoanResource($loan->refresh()->load(LoanController::DETAIL));
    }
}
