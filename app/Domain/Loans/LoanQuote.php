<?php

declare(strict_types=1);

namespace App\Domain\Loans;

use App\Domain\Loans\Schedule\LoanSchedule;
use App\Domain\Shared\Money;

/**
 * What a loan would look like and whether the member can have it now (LoanEligibility::quote()).
 */
final readonly class LoanQuote
{
    /**
     * @param  list<string>  $problems  empty when the borrower qualifies (guarantors aside)
     */
    public function __construct(
        public LoanSchedule $schedule,
        public Money $fee,
        public Money $freeSavings,
        public Money $owedOnOtherLoans,
        public Money $limit,
        public array $problems,
    ) {}

    public function eligible(): bool
    {
        return $this->problems === [];
    }

    /**
     * What the borrower would receive: the principal less the fee.
     */
    public function net(): Money
    {
        return $this->schedule->principal->minus($this->fee);
    }
}
