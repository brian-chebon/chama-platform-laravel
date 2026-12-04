<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loans;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Actions\DecideLoanApproval;
use App\Domain\Loans\Models\Loan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoanDecisionRequest;
use App\Http\Resources\V1\LoanResource;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Loans')]
final class LoanApprovalDecisionController extends Controller
{
    #[Endpoint('Approve or reject a loan', 'Officials, online only: the second official decides a recommended loan. Not the one who recommended it, and not the borrower. Approving checks the rules again; rejecting closes the loan. 404 when nothing is waiting.')]
    #[ResponseFromFile('docs/api/responses/loans.decision.json')]
    public function __invoke(LoanDecisionRequest $request, Loan $loan, CurrentGroup $currentGroup, DecideLoanApproval $decide): LoanResource
    {
        Gate::authorize('decide', $loan);

        $approval = Approval::query()
            ->where('subject_type', $loan->getMorphClass())
            ->where('subject_id', $loan->getKey())
            ->where('action', ApprovalAction::LoanApproval)
            ->where('status', ApprovalStatus::Pending)
            ->firstOrFail();

        $decide->handle($approval, $currentGroup->membership(), $request->approves(), $request->input('note'));

        return new LoanResource($loan->refresh()->load(LoanController::DETAIL));
    }
}
