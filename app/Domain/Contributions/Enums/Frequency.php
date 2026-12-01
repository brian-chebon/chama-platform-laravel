<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Enums;

enum Frequency: string
{
    case Weekly = 'weekly';
    case Biweekly = 'biweekly';
    case Monthly = 'monthly';
    case PerMeeting = 'per_meeting';
}
