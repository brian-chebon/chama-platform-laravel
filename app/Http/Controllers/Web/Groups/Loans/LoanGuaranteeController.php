<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Loans\Actions\RespondToGuarantee;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanGuarantor;
use App\Http\Requests\Web\LoanFormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class LoanGuaranteeController extends LoanStepController
{
    public function __invoke(LoanFormRequest $request, Loan $loan, RespondToGuarantee $respond): RedirectResponse
    {
        abort_unless(Gate::allows('view', $loan), 404);
        Gate::authorize('guarantee', $loan);
        $accept = $request->boolean('approve');

        return $this->step(
            $loan,
            fn (): LoanGuarantor => $respond->handle($loan, $this->currentGroup->membership(), $accept),
            $accept ? __('You are now a guarantor on this loan.') : __('You declined to guarantee this loan.'),
        );
    }
}
