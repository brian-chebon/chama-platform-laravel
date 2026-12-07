<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Loans\Actions\MarkLoanDefaulted;
use App\Domain\Loans\Models\Loan;
use App\Http\Requests\Web\LoanFormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class LoanDefaultController extends LoanStepController
{
    public function __invoke(LoanFormRequest $request, Loan $loan, MarkLoanDefaulted $markDefaulted): RedirectResponse
    {
        Gate::authorize('decide', $loan);

        return $this->step(
            $loan,
            fn (): Loan => $markDefaulted->handle($loan, $this->currentGroup->membership()),
            __('Marked defaulted. Two officials can now write it off.'),
        );
    }
}
