<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * Why a payment couldn't be counted on arrival, so officials know what to look at.
 */
enum C2bUnmatchedReason: string
{
    /** A till payment, or a paybill one with the account number left empty. */
    case NoAccountNumber = 'no_account_number';

    /** The account number isn't a member number in this group. */
    case UnknownAccount = 'unknown_account';

    /** The member can't contribute now (not active, say), so the money can't be counted for them yet. */
    case MemberCannotContribute = 'member_cannot_contribute';

    /** The group has no open contribution schedule, or several, so there's no telling which one it is for. */
    case ScheduleUnclear = 'schedule_unclear';
}
