<?php

declare(strict_types=1);

namespace App\Domain\Approvals\Enums;

enum ApprovalStatus: string
{
    /** Waiting for a second official. */
    case Pending = 'pending';

    case Approved = 'approved';

    case Rejected = 'rejected';
}
