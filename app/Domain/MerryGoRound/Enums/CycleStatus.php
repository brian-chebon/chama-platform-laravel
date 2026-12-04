<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Enums;

enum CycleStatus: string
{
    case Active = 'active';

    /** Every slot paid out or skipped. */
    case Completed = 'completed';
}
