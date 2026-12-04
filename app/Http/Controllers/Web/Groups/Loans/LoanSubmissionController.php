<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Loans\Actions\SubmitLoan;
use App\Domain\Loans\Models\Loan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class LoanSubmissionController extends LoanStepController
{
    public function __invoke(Loan $loan, SubmitLoan $submit): RedirectResponse
    {
        abort_unless(Gate::allows('view', $loan), 404);
        Gate::authorize('update', $loan);

        return $this->step($loan, fn (): Loan => $submit->handle($loan), __('Submitted. Two officials will decide.'));
    }
}
