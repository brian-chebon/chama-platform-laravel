<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Loans\Actions\DecideLoanWriteOff;
use App\Domain\Loans\Models\Loan;
use App\Http\Requests\Web\LoanFormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * A second official writes off a defaulted loan, or keeps it defaulted.
 */
final class LoanWriteOffDecisionController extends LoanStepController
{
    public function __invoke(LoanFormRequest $request, Loan $loan, DecideLoanWriteOff $decide): RedirectResponse
    {
        Gate::authorize('decide', $loan);

        $approval = Approval::query()
            ->where('subject_type', $loan->getMorphClass())
            ->where('subject_id', $loan->getKey())
            ->where('action', ApprovalAction::LoanWriteOff)
            ->where('status', ApprovalStatus::Pending)
            ->firstOrFail();
        $approve = $request->boolean('approve');

        return $this->step(
            $loan,
            fn (): Approval => $decide->handle($approval, $this->currentGroup->membership(), $approve, $request->input('note')),
            $approve ? __('Written off. The books show the loss.') : __('Not written off. The loan stays defaulted.'),
        );
    }
}
