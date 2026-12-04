<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * Where a paybill or till payment stands (SPEC §10).
 */
enum C2bReceiptStatus: string
{
    /** Counted at once as the member's contribution. */
    case Matched = 'matched';

    /** Held in 2900 (unallocated receipts) until two officials say whose it is. */
    case Unallocated = 'unallocated';

    /** Moved out of 2900 to a member's contribution, with two approvals. */
    case Allocated = 'allocated';
}
