<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * Where a prompt stands. Pending until Safaricom's callback or a status query settles it. Failed can still become paid
 * if a late callback says the money arrived; paid is final.
 */
enum StkStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
}
