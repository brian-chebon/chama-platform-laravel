<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

enum ReconciliationIssueStatus: string
{
    case Open = 'open';

    case Resolved = 'resolved';
}
