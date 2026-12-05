<?php

declare(strict_types=1);

namespace App\Domain\Fines\Enums;

enum FineStatus: string
{
    /** Charged and owed. */
    case Outstanding = 'outstanding';

    /** Paid in full, at once or in parts. */
    case Paid = 'paid';

    /** Cancelled by two officials: the charge was reversed in the ledger. */
    case Waived = 'waived';
}
