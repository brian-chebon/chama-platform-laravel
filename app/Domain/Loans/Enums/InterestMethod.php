<?php

declare(strict_types=1);

namespace App\Domain\Loans\Enums;

enum InterestMethod: string
{
    /** Interest on the original principal for the whole term. */
    case Flat = 'flat';

    /** Equal payments (annuity), with interest on the remaining balance each month. */
    case Reducing = 'reducing';
}
