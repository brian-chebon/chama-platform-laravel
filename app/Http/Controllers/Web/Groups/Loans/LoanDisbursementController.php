<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Loans\Actions\DisburseLoan;
use App\Domain\Loans\Models\Loan;
use App\Http\Requests\Web\LoanFormRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class LoanDisbursementController extends LoanStepController
{
    public function __invoke(LoanFormRequest $request, Loan $loan, DisburseLoan $disburse): RedirectResponse
    {
        Gate::authorize('handleMoney', $loan);
        $on = CarbonImmutable::parse($request->string('disbursed_on')->toString(), $this->currentGroup->get()->timezone);

        return $this->step(
            $loan,
            fn (): Loan => $disburse->handle($loan, $this->currentGroup->membership(), PaymentMethod::from($request->string('method')->toString()), $on),
            __('Paid out. The first installment falls due in a month.'),
        );
    }
}
