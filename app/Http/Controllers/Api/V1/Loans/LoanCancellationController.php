<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loans;

use App\Domain\Loans\Actions\CancelLoan;
use App\Domain\Loans\Models\Loan;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LoanResource;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Loans')]
final class LoanCancellationController extends Controller
{
    #[Endpoint('Withdraw a loan', 'Cancels a draft, submitted or approved loan; a waiting approval is closed as withdrawn. The borrower or an official.')]
    #[ResponseFromFile('docs/api/responses/loans.cancel.json')]
    public function __invoke(Loan $loan, CancelLoan $action): LoanResource
    {
        abort_unless(Gate::allows('view', $loan), 404);
        Gate::authorize('update', $loan);

        $action->handle($loan);

        return new LoanResource($loan->refresh()->load(LoanController::DETAIL));
    }
}
