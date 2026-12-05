<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Enums;

enum MeetingStatus: string
{
    /** Planned; attendance can be marked. */
    case Scheduled = 'scheduled';

    /** Closed by an official: attendance is final and its fines are charged. */
    case Held = 'held';

    case Cancelled = 'cancelled';
}
