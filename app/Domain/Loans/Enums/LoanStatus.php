<?php

declare(strict_types=1);

namespace App\Domain\Loans\Enums;

/**
 * Where a loan is in its life (SPEC §7): draft → submitted → approved (two officials) → active (disbursed) → repaid.
 * Other exits: rejected, cancelled, and defaulted → written off.
 */
enum LoanStatus: string
{
    /** Filled in; guarantors are being asked. Only the borrower and officials see it. */
    case Draft = 'draft';

    /** Sent for a decision, with its guarantors in place. */
    case Submitted = 'submitted';

    /** Two officials agreed; waiting for the money to go out. */
    case Approved = 'approved';

    case Rejected = 'rejected';

    case Cancelled = 'cancelled';

    /** Disbursed, with installments to pay. */
    case Active = 'active';

    case Repaid = 'repaid';

    case Defaulted = 'defaulted';

    case WrittenOff = 'written_off';

    /**
     * Statuses during which the guarantors' pledges hold part of their savings (SPEC §7).
     *
     * @return list<self>
     */
    public static function holdingGuarantees(): array
    {
        return [self::Submitted, self::Approved, self::Active, self::Defaulted];
    }

    /**
     * Statuses in which principal is, or is about to be, owed: they count against the borrower's limit.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Submitted, self::Approved, self::Active, self::Defaulted];
    }

    /**
     * The borrower or an official may still withdraw it.
     */
    public function isCancellable(): bool
    {
        return in_array($this, [self::Draft, self::Submitted, self::Approved], true);
    }
}
