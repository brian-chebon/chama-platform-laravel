<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Enums;

/**
 * A slot's state (SPEC §8). A swap is recorded on the slot (`swapped_at`) rather than as a state of its own, because a
 * swapped slot still waits for its payout like any other.
 */
enum SlotStatus: string
{
    case Pending = 'pending';
    case PaidOut = 'paid_out';
    case Skipped = 'skipped';
}
