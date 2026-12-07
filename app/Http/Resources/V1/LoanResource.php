<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanGuarantor;
use App\Domain\Loans\Models\LoanInstallment;
use App\Domain\Loans\Models\LoanRepayment;
use App\Domain\Shared\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A loan with its guarantors; the detail view adds the schedule, the repayments and the latest approval.
 *
 * @mixin Loan
 */
final class LoanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'product' => ['id' => $this->product_id, 'name' => $this->product->name],
            'member' => ['id' => $this->member_id, 'member_no' => $this->member->member_no, 'name' => $this->member->user->name],
            'principal' => $this->principal_minor,
            'fee' => $this->fee_minor,
            'net_disbursement' => $this->netDisbursement(),
            'interest_method' => $this->interest_method->value,
            'rate_bp' => $this->rate_bp,
            'term_months' => $this->term_months,
            'penalty_bp' => $this->penalty_bp,
            'grace_days' => $this->grace_days,
            'purpose' => $this->purpose,
            'guarantors' => $this->guarantors->map(fn (LoanGuarantor $g): array => [
                'id' => $g->id,
                'member' => ['id' => $g->guarantor_id, 'member_no' => $g->guarantor->member_no, 'name' => $g->guarantor->user->name],
                'amount' => $g->amount_minor,
                'status' => $g->status->value,
                'responded_at' => $g->responded_at?->toIso8601String(),
            ])->values(),
            'outstanding' => $this->whenLoaded('installments', fn (): Money => $this->outstanding()),
            'installments' => $this->whenLoaded('installments', fn () => $this->installments->map(fn (LoanInstallment $i): array => [
                'number' => $i->number,
                'due_on' => $i->due_on->toDateString(),
                'principal' => $i->principal_minor,
                'interest' => $i->interest_minor,
                'penalty' => $i->penalty_minor,
                'paid' => ['principal' => $i->principal_paid_minor, 'interest' => $i->interest_paid_minor, 'penalty' => $i->penalty_paid_minor],
                'owed' => $i->owed(),
                'paid_on' => $i->paid_on?->toDateString(),
            ])->values()),
            'repayments' => $this->whenLoaded('repayments', fn () => $this->repayments->sortByDesc('received_on')->map(fn (LoanRepayment $r): array => [
                'id' => $r->id,
                'amount' => $r->amount_minor,
                'penalty' => $r->penalty_minor,
                'interest' => $r->interest_minor,
                'principal' => $r->principal_minor,
                'method' => $r->method->value,
                'received_on' => $r->received_on->toDateString(),
            ])->values()),
            'approval' => $this->whenLoaded('approvals', function (): ?array {
                // The decision on the loan itself; a write-off request is shown on the web loan page only.
                $latest = $this->approvals->where('action', ApprovalAction::LoanApproval)->sortByDesc('created_at')->first();

                return $latest instanceof Approval ? [
                    'id' => $latest->id,
                    'status' => $latest->status->value,
                    'maker' => ['id' => $latest->maker_id, 'name' => $latest->maker->user->name],
                    'reason' => $latest->reason,
                    'checker' => $latest->checker_id === null ? null : ['id' => $latest->checker_id, 'name' => $latest->checker?->user->name],
                    'decision_note' => $latest->decision_note,
                    'decided_at' => $latest->decided_at?->toIso8601String(),
                ] : null;
            }),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'disbursed_on' => $this->disbursed_on?->toDateString(),
            'disbursement_method' => $this->disbursement_method?->value,
            'repaid_at' => $this->repaid_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
