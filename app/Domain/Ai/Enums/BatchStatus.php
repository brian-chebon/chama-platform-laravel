<?php

declare(strict_types=1);

namespace App\Domain\Ai\Enums;

/**
 * Where a Message Batch is: sent and being worked through, or ended with its results collected (ADR 0016).
 */
enum BatchStatus: string
{
    case Submitted = 'submitted';
    case Ended = 'ended';
}
