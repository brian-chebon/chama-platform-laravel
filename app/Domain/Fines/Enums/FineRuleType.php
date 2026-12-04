<?php

declare(strict_types=1);

namespace App\Domain\Fines\Enums;

/**
 * The kinds of fine rule (SPEC §6).
 */
enum FineRuleType: string
{
    /** A contribution period still not fully paid when its grace days run out. Applied by the scheduler. */
    case LateContribution = 'late_contribution';

    /** Missing a meeting. Applied from attendance once meetings exist (SPEC §9). */
    case Absence = 'absence';

    /** Arriving late to a meeting. Applied from attendance once meetings exist (SPEC §9). */
    case LateArrival = 'late_arrival';

    /** Anything else the group's constitution fines for, charged by an official. */
    case Custom = 'custom';

    /**
     * Whether a rule of this type may be a share of the amount due rather than a fixed amount.
     */
    public function allowsRate(): bool
    {
        return $this === self::LateContribution;
    }
}
