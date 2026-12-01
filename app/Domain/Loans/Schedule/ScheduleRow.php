<?php

declare(strict_types=1);

namespace App\Domain\Loans\Schedule;

use App\Domain\Shared\Money;

final readonly class ScheduleRow
{
    public function __construct(
        public int $number,
        public Money $principal,
        public Money $interest,
        public Money $balanceAfter,
    ) {}

    public function payment(): Money
    {
        return $this->principal->plus($this->interest);
    }

    /**
     * @return array{n: int, principal_minor: int, interest_minor: int, payment_minor: int, balance_minor: int}
     */
    public function toArray(): array
    {
        return [
            'n' => $this->number,
            'principal_minor' => $this->principal->minor,
            'interest_minor' => $this->interest->minor,
            'payment_minor' => $this->payment()->minor,
            'balance_minor' => $this->balanceAfter->minor,
        ];
    }
}
