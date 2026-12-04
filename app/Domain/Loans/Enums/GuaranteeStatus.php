<?php

declare(strict_types=1);

namespace App\Domain\Loans\Enums;

/**
 * A guarantor's answer. Only an accepted pledge counts towards a loan and locks the guarantor's savings.
 */
enum GuaranteeStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
}
