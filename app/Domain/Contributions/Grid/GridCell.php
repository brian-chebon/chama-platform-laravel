<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Grid;

use App\Domain\Shared\Money;

final readonly class GridCell
{
    public function __construct(
        public CellStatus $status,
        public Money $expected,
        public Money $covered,
    ) {}

    /**
     * @return array{status: string, expected: Money, covered: Money}
     */
    public function toArray(): array
    {
        return ['status' => $this->status->value, 'expected' => $this->expected, 'covered' => $this->covered];
    }
}
