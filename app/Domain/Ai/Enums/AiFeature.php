<?php

declare(strict_types=1);

namespace App\Domain\Ai\Enums;

/**
 * What a Claude request was for, in the usage log (SPEC §20).
 */
enum AiFeature: string
{
    case MinutesSummary = 'minutes_summary';
    case Ask = 'ask';
    case MonthlySummary = 'monthly_summary';
}
