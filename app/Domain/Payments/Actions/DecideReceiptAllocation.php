<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Enums\C2bReceiptStatus;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Exceptions\ReceiptNotAllocatable;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Payments\Models\ReconciliationIssue;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A second official approves or rejects an allocation. Approving records the member's contribution out of 2900
 * (Dr 2900, Cr the schedule's account), dated the day the money arrived, and closes the reconciliation issue, all in
 * the same transaction as the decision.
 */
final readonly class DecideReceiptAllocation
{
    public function __construct(
        private TwoOfficials $twoOfficials,
        private RecordContribution $recordContribution,
        private CurrentGroup $currentGroup,
    ) {}

    /**
     * Throws ReceiptNotAllocatable or InvalidContribution (from the approval step) if the payment was allocated, or the
     * member or schedule can no longer take it, since the request.
     *
     * @throws ApprovalRefused
     */
    public function handle(Approval $approval, Membership $checker, bool $approve, ?string $note = null): Approval
    {
        if ($approval->action !== ApprovalAction::ReceiptAllocation) {
            throw new InvalidArgumentException("Approval {$approval->getKey()} is not a receipt allocation.");
        }

        return $this->twoOfficials->decide($approval, $checker, $approve, $note, function (Approval $approval) use ($checker): void {
            $receipt = MpesaC2bReceipt::query()->lockForUpdate()->whereKey($approval->subject_id)->firstOrFail();

            if (! $receipt->isUnallocated()) {
                throw ReceiptNotAllocatable::notUnallocated();
            }

            $member = Membership::query()->whereKey($approval->details['member_id'] ?? null)->firstOrFail();
            $schedule = ContributionSchedule::query()->whereKey($approval->details['schedule_id'] ?? null)->firstOrFail();
            $receivedOn = CarbonImmutable::instance($receipt->paid_at)->setTimezone($this->currentGroup->get()->timezone)->startOfDay();

            $contribution = $this->recordContribution->handle(
                $member,
                $schedule,
                $receipt->amount_minor,
                PaymentMethod::Mpesa,
                $receivedOn,
                recordedBy: $checker,
                idempotencyKey: "c2b-allocation:{$receipt->getKey()}",
                fromSuspense: true,
            );

            $receipt->forceFill([
                'status' => C2bReceiptStatus::Allocated,
                'member_id' => $member->getKey(),
                'schedule_id' => $schedule->getKey(),
                'contribution_id' => $contribution->getKey(),
                'allocated_at' => now(),
            ])->save();

            ReconciliationIssue::resolve(ReconciliationIssueType::UnallocatedReceipt, $receipt, 'allocated');
        });
    }
}
