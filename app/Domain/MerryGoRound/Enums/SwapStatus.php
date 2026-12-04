<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Enums;

/**
 * A swap of places: the member asking, then the other member agreeing, then an official confirming (SPEC §8).
 */
enum SwapStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Confirmed = 'confirmed';
    case Declined = 'declined';
}
