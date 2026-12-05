<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

enum ReconciliationTrigger: string
{
    /** The nightly run at 02:00 EAT. */
    case Schedule = 'schedule';

    /** An official asked for a run from the reconciliation page. */
    case Manual = 'manual';
}
