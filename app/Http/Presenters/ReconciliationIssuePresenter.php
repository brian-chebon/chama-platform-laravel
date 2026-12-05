<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Payments\Enums\IssueOutcome;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Payments\Models\ReconciliationRun;
use Illuminate\Support\Collection;

/**
 * One issue as the reconciliation page shows it (SPEC §10, §16): what happened, the payment or the 2900 difference
 * behind it, and the request waiting for a second official, if any.
 */
final readonly class ReconciliationIssuePresenter
{
    /**
     * @param  Collection<string, Approval>  $approvals  pending, keyed by subject: the payment for allocations, the
     *                                                   issue for resolutions
     * @param  Collection<string, Membership>  $members  the members those approvals name
     * @param  Collection<string, ContributionSchedule>  $schedules  likewise
     */
    public function __construct(
        private Collection $approvals,
        private Collection $members,
        private Collection $schedules,
        private string $timezone,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(ReconciliationIssue $issue): array
    {
        return [
            'id' => $issue->id,
            'type' => $issue->type->value,
            'outcomes' => array_map(fn (IssueOutcome $o): string => $o->value, $issue->type->outcomes()),
            'opened_at' => $issue->created_at?->setTimezone($this->timezone)->format('Y-m-d H:i'),
            'resolution' => $issue->resolution,
            'resolved_at' => $issue->resolved_at?->setTimezone($this->timezone)->format('Y-m-d H:i'),
            'payment' => $this->payment($issue),
            'suspense' => $issue->subject instanceof ReconciliationRun ? [
                'ledger' => $issue->subject->suspense_ledger_minor,
                'records' => $issue->subject->suspense_records_minor,
                'difference' => $issue->subject->suspenseDifference(),
            ] : null,
            'approval' => $issue->isOpen() ? $this->approval($issue) : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function payment(ReconciliationIssue $issue): ?array
    {
        $subject = $issue->subject;

        if ($subject instanceof MpesaC2bReceipt) {
            return [
                'kind' => 'paybill',
                'reference' => $subject->trans_id,
                'amount' => $subject->amount_minor,
                'requested' => null,
                'at' => $subject->paid_at->setTimezone($this->timezone)->format('Y-m-d H:i'),
                'account' => $subject->bill_ref,
                'reason' => $subject->unmatched_reason?->value,
                'payer' => trim(($subject->payer_first_name ?? '').' '.($subject->msisdn_masked ?? '')),
                'member' => $this->member($subject->member),
                'schedule' => null,
            ];
        }

        if ($subject instanceof MpesaStkRequest) {
            return [
                'kind' => 'prompt',
                'reference' => $subject->mpesa_receipt,
                'amount' => $subject->paid_amount_minor ?? $subject->amount_minor,
                'requested' => $subject->amount_minor,
                'at' => ($subject->paid_at ?? $subject->created_at)?->setTimezone($this->timezone)->format('Y-m-d H:i'),
                'account' => $subject->account_reference,
                'reason' => null,
                'payer' => $subject->phone_masked,
                'member' => $this->member($subject->member),
                'schedule' => $subject->schedule->name,
            ];
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function approval(ReconciliationIssue $issue): ?array
    {
        $approval = $this->approvals->get($issue->type->isAllocation() ? $issue->subject_id : $issue->id);

        if (! $approval instanceof Approval) {
            return null;
        }

        $details = $approval->details ?? [];

        return [
            'id' => $approval->id,
            'maker_id' => $approval->maker_id,
            'maker' => $approval->maker->user->name,
            'reason' => $approval->reason,
            'member' => $this->member($this->members->get($details['member_id'] ?? '')),
            'schedule' => $this->schedules->get($details['schedule_id'] ?? '')?->name,
            'outcome' => $details['outcome'] ?? null,
            'receipt' => $details['receipt'] ?? null,
            'paid_on' => $details['paid_on'] ?? null,
        ];
    }

    /**
     * @return array{member_no: string, name: string}|null
     */
    private function member(?Membership $member): ?array
    {
        return $member instanceof Membership ? ['member_no' => $member->member_no, 'name' => $member->user->name] : null;
    }
}
