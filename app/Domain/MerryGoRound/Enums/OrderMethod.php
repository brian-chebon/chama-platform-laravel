<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Enums;

/**
 * How a cycle's order is set (SPEC §8): drawn at random when it starts, or as the officials list it.
 */
enum OrderMethod: string
{
    case Random = 'random';
    case Fixed = 'fixed';
}
