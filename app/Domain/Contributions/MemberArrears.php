<?php

declare(strict_types=1);

namespace App\Domain\Contributions;

use App\Domain\Shared\Money;

final readonly class MemberArrears
{
    public function __construct(
        public string $memberId,
        public Money $expected,
        public Money $paid,
    ) {}

    /**
     * What is still owed, never below zero.
     */
    public function arrears(): Money
    {
        return $this->expected->greaterThan($this->paid) ? $this->expected->minus($this->paid) : Money::zero();
    }

    /**
     * What has been paid ahead of the schedule.
     */
    public function advance(): Money
    {
        return $this->paid->greaterThan($this->expected) ? $this->paid->minus($this->expected) : Money::zero();
    }

    /**
     * @return array{member_id: string, expected: Money, paid: Money, arrears: Money, advance: Money}
     */
    public function toArray(): array
    {
        return [
            'member_id' => $this->memberId,
            'expected' => $this->expected,
            'paid' => $this->paid,
            'arrears' => $this->arrears(),
            'advance' => $this->advance(),
        ];
    }
}
