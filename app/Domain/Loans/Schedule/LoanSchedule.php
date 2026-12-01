<?php

declare(strict_types=1);

namespace App\Domain\Loans\Schedule;

use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Shared\Money;

final readonly class LoanSchedule
{
    /**
     * @param  list<ScheduleRow>  $rows
     * @param  Money|null  $installment  the level payment for reducing loans; null for flat and interest-free ones
     */
    public function __construct(
        public InterestMethod $method,
        public Money $principal,
        public int $rateBp,
        public array $rows,
        public ?Money $installment,
    ) {}

    public function totalInterest(): Money
    {
        return array_reduce($this->rows, fn (Money $sum, ScheduleRow $row): Money => $sum->plus($row->interest), Money::zero());
    }

    public function totalPayable(): Money
    {
        return $this->principal->plus($this->totalInterest());
    }
}
