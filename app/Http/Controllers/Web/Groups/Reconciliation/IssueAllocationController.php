<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reconciliation;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Payments\Actions\DecideReceiptAllocation;
use App\Domain\Payments\Actions\RequestReceiptAllocation;
use App\Domain\Payments\HeldInSuspense;
use App\Domain\Payments\Models\ReconciliationIssue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Allocating a payment held in 2900 to a member's contribution (SPEC §4, §10): `store` proposes, `update` decides.
 */
final class IssueAllocationController extends ReconciliationStepController
{
    public function store(Request $request, ReconciliationIssue $issue, RequestReceiptAllocation $allocations): RedirectResponse
    {
        $data = $request->validate([
            'member_id' => ['required', 'string', 'size:26'],
            'schedule_id' => ['required', 'string', 'size:26'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $member = Membership::query()->find((string) $data['member_id']) ?? throw ValidationException::withMessages(['member_id' => __('Choose a member of this group.')]);
        $schedule = ContributionSchedule::query()->find((string) $data['schedule_id']) ?? throw ValidationException::withMessages(['schedule_id' => __("Choose one of this group's schedules.")]);
        $payment = $this->payment($issue);

        return $this->step(
            fn (): Approval => $allocations->handle($payment, $this->currentGroup->membership(), $member, $schedule, $data['reason']),
            __('Asked to allocate the payment. Another official approves it.'),
        );
    }

    public function update(Request $request, ReconciliationIssue $issue, DecideReceiptAllocation $allocations): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:255']]);
        $payment = $this->payment($issue);
        $approval = Approval::query()
            ->where('action', ApprovalAction::ReceiptAllocation)
            ->where('status', ApprovalStatus::Pending)
            ->where('subject_type', $payment->getMorphClass())
            ->where('subject_id', $payment->getKey())
            ->firstOrFail();
        $approve = (bool) $data['approve'];

        return $this->step(
            fn (): Approval => $allocations->handle($approval, $this->currentGroup->membership(), $approve, $data['note'] ?? null),
            $approve ? __('Allocated: the payment now counts as the member\'s contribution.') : __('The allocation was rejected.'),
        );
    }

    private function payment(ReconciliationIssue $issue): HeldInSuspense&Model
    {
        $payment = $issue->type->isAllocation() ? $issue->subject : null;
        abort_unless($payment instanceof HeldInSuspense, 404);

        return $payment;
    }
}
