<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Approvals\Models\Approval;
use App\Domain\Loans\Actions\RequestLoanApproval;
use App\Domain\Loans\Models\Loan;
use App\Http\Requests\Web\LoanFormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class LoanRecommendationController extends LoanStepController
{
    public function __invoke(LoanFormRequest $request, Loan $loan, RequestLoanApproval $recommend): RedirectResponse
    {
        Gate::authorize('decide', $loan);

        return $this->step(
            $loan,
            fn (): Approval => $recommend->handle($loan, $this->currentGroup->membership(), $request->string('reason')->toString()),
            __('Recommended. Another official decides.'),
        );
    }
}
