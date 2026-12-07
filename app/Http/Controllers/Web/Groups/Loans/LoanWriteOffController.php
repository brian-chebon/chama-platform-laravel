<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Approvals\Models\Approval;
use App\Domain\Loans\Actions\RequestLoanWriteOff;
use App\Domain\Loans\Models\Loan;
use App\Http\Requests\Web\LoanFormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * An official asks to write off a defaulted loan; another decides ({@see LoanWriteOffDecisionController}).
 */
final class LoanWriteOffController extends LoanStepController
{
    public function __invoke(LoanFormRequest $request, Loan $loan, RequestLoanWriteOff $ask): RedirectResponse
    {
        Gate::authorize('decide', $loan);

        return $this->step(
            $loan,
            fn (): Approval => $ask->handle(
                $loan,
                $this->currentGroup->membership(),
                $request->string('reason')->toString(),
                $request->boolean('from_guarantors'),
            ),
            __('Asked. Another official decides.'),
        );
    }
}
