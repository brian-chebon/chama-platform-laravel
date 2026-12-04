<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Loans\Actions\DecideLoanApproval;
use App\Domain\Loans\Models\Loan;
use App\Http\Requests\Web\LoanFormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class LoanDecisionController extends LoanStepController
{
    public function __invoke(LoanFormRequest $request, Loan $loan, DecideLoanApproval $decide): RedirectResponse
    {
        Gate::authorize('decide', $loan);
        $approval = Approval::query()
            ->where('subject_type', $loan->getMorphClass())
            ->where('subject_id', $loan->getKey())
            ->where('action', ApprovalAction::LoanApproval)
            ->where('status', ApprovalStatus::Pending)
            ->firstOrFail();
        $approve = $request->boolean('approve');

        return $this->step(
            $loan,
            fn (): Approval => $decide->handle($approval, $this->currentGroup->membership(), $approve, $request->input('note')),
            $approve ? __('Approved. The treasurer can pay it out.') : __('Rejected. The borrower can see why.'),
        );
    }
}
