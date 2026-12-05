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
use App\Domain\Payments\Exceptions\ReceiptNotAllocatable;
use App\Domain\Payments\HeldInSuspense;
use App\Domain\Payments\Models\ReconciliationIssue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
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
            $payment = $this->lockedPayment($approval);

            if (! $payment->isUnallocated()) {
                throw ReceiptNotAllocatable::notUnallocated();
            }

            $member = Membership::query()->whereKey($approval->details['member_id'] ?? null)->firstOrFail();
            $schedule = ContributionSchedule::query()->whereKey($approval->details['schedule_id'] ?? null)->firstOrFail();
            $receivedOn = $payment->receivedAt()->setTimezone($this->currentGroup->get()->timezone)->startOfDay();

            $contribution = $this->recordContribution->handle(
                $member,
                $schedule,
                $payment->heldAmount(),
                PaymentMethod::Mpesa,
                $receivedOn,
                recordedBy: $checker,
                idempotencyKey: $payment->allocationKey(),
                fromSuspense: true,
            );

            $payment->markAllocated($member, $schedule, $contribution);
            ReconciliationIssue::resolve($payment->suspenseIssue(), $payment, 'allocated');
        });
    }

    private function lockedPayment(Approval $approval): HeldInSuspense&Model
    {
        $class = Relation::getMorphedModel($approval->subject_type) ?? $approval->subject_type;

        if (! is_a($class, Model::class, true) || ! is_a($class, HeldInSuspense::class, true)) {
            throw new InvalidArgumentException("Approval {$approval->getKey()} is not about a payment held in 2900.");
        }

        return $class::query()->lockForUpdate()->whereKey($approval->subject_id)->firstOrFail();
    }
}
