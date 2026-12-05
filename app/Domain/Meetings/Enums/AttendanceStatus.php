<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Enums;

/**
 * How a member attended a meeting (SPEC §9). An apology is an absence the group excuses, so it is never fined.
 */
enum AttendanceStatus: string
{
    case Present = 'present';
    case Late = 'late';
    case Absent = 'absent';
    case Apology = 'apology';
}
