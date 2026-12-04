<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Loans\Actions\CancelLoan;
use App\Domain\Loans\Models\Loan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class LoanCancellationController extends LoanStepController
{
    public function __invoke(Loan $loan, CancelLoan $cancel): RedirectResponse
    {
        abort_unless(Gate::allows('view', $loan), 404);
        Gate::authorize('update', $loan);

        return $this->step($loan, fn (): Loan => $cancel->handle($loan), __('The loan was withdrawn.'));
    }
}
