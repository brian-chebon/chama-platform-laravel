<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * What needs an official's attention (SPEC §10, ADR 0011). Receipts are raised as they arrive; the reconciliation
 * run raises the rest, and closes any whose cause has gone away.
 */
enum ReconciliationIssueType: string
{
    /** A paybill or till payment sitting in 2900 until it is allocated. */
    case UnallocatedReceipt = 'unallocated_receipt';

    /** A paid prompt whose money went to 2900, because the member left or the schedule closed while it was open. */
    case UnmatchedPrompt = 'unmatched_prompt';

    /** A prompt still pending a day after it was sent: neither the callback nor any status query settled it. */
    case StuckPrompt = 'stuck_prompt';

    /** A prompt settled as paid by a status query, which reports no M-Pesa receipt. */
    case MissingReceipt = 'missing_receipt';

    /** Safaricom reported a different amount from the one asked for. It was counted at Safaricom's amount. */
    case AmountMismatch = 'amount_mismatch';

    /** 2900 in the ledger differs from the payments the records say are waiting there. */
    case SuspenseMismatch = 'suspense_mismatch';

    /**
     * Allocation moves money out of 2900 and has its own approval; the other kinds are closed by a resolution.
     */
    public function isAllocation(): bool
    {
        return in_array($this, [self::UnallocatedReceipt, self::UnmatchedPrompt], true);
    }

    /**
     * What the two officials may decide for this kind of issue.
     *
     * @return list<IssueOutcome>
     */
    public function outcomes(): array
    {
        return match ($this) {
            self::UnallocatedReceipt, self::UnmatchedPrompt => [],
            self::StuckPrompt => [IssueOutcome::Paid, IssueOutcome::NotPaid],
            self::MissingReceipt => [IssueOutcome::Receipt],
            self::AmountMismatch, self::SuspenseMismatch => [IssueOutcome::Acknowledge],
        };
    }
}
