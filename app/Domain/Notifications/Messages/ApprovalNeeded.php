<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Messages;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Notifications\NotificationType;
use App\Domain\Shared\QueueName;
use Illuminate\Queue\Attributes\Queue;

/**
 * Another official asked for something a second official must approve (SPEC §1, ADR 0009).
 */
#[Queue(QueueName::Notifications)]
final class ApprovalNeeded extends GroupMessage
{
    public function __construct(
        string $groupId,
        string $groupName,
        public readonly string $maker,
        public readonly ApprovalAction $action,
        public readonly string $reason,
    ) {
        parent::__construct($groupId, $groupName);
    }

    public function type(): NotificationType
    {
        return NotificationType::ApprovalNeeded;
    }

    public function title(): string
    {
        return __('Your approval is needed');
    }

    public function body(): string
    {
        $what = match ($this->action) {
            ApprovalAction::FineWaiver => __('to waive a fine'),
            ApprovalAction::IssueResolution => __('to close a reconciliation issue'),
            ApprovalAction::LoanApproval => __('to approve a loan'),
            ApprovalAction::LoanWriteOff => __('to write off a loan'),
            ApprovalAction::MgrPayout => __('to pay out a merry-go-round round'),
            ApprovalAction::ReceiptAllocation => __('to allocate an M-Pesa payment'),
        };

        return __(':name asks :what: “:reason”', ['name' => $this->maker, 'what' => $what, 'reason' => $this->reason]);
    }

    public function path(): string
    {
        return $this->action === ApprovalAction::LoanApproval ? '/loans' : '/';
    }
}
