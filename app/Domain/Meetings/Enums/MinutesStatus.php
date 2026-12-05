<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Enums;

/**
 * Minutes go draft → reviewed (by the secretary) → published (SPEC §9). Only published minutes reach members.
 */
enum MinutesStatus: string
{
    case Draft = 'draft';
    case Reviewed = 'reviewed';
    case Published = 'published';
}
