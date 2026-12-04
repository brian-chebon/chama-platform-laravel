<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Loans\Actions\RecordLoanRepayment;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanRepayment;
use App\Http\Requests\Web\LoanFormRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class LoanRepaymentController extends LoanStepController
{
    public function store(LoanFormRequest $request, Loan $loan, RecordLoanRepayment $record): RedirectResponse
    {
        Gate::authorize('handleMoney', $loan);
        $amount = $request->money();
        $on = CarbonImmutable::parse($request->string('received_on')->toString(), $this->currentGroup->get()->timezone);

        return $this->step(
            $loan,
            fn (): LoanRepayment => $record->handle($loan, $amount, PaymentMethod::from($request->string('method')->toString()), $on, $this->currentGroup->membership()),
            __('Recorded a repayment of :amount.', ['amount' => (string) $amount]),
        );
    }
}
