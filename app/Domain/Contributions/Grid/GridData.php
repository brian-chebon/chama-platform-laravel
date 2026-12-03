<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Grid;

use Carbon\CarbonImmutable;

final readonly class GridData
{
    /**
     * @param  list<CarbonImmutable>  $dueDates  the columns, oldest first
     * @param  int  $earlier  due periods before the first column (counted in the totals, not shown)
     * @param  list<GridRow>  $rows
     */
    public function __construct(
        public array $dueDates,
        public int $earlier,
        public array $rows,
    ) {}
}
