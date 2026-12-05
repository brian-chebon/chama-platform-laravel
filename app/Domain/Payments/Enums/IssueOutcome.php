<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * How two officials close a reconciliation issue that isn't an allocation (SPEC §10, ADR 0011).
 */
enum IssueOutcome: string
{
    /** A stuck prompt was paid: the M-Pesa statement shows its receipt. Counts the money. */
    case Paid = 'paid';

    /** A stuck prompt was never paid. Marks it failed. */
    case NotPaid = 'not_paid';

    /** The receipt a status query couldn't give, copied from the M-Pesa statement. */
    case Receipt = 'receipt';

    /** Looked at and explained, with nothing to change: the reason says why. */
    case Acknowledge = 'acknowledge';

    /** Paid and Receipt need the receipt from the M-Pesa statement. */
    public function needsReceipt(): bool
    {
        return $this === self::Paid || $this === self::Receipt;
    }
}
