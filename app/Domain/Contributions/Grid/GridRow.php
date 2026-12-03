<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Grid;

use App\Domain\Contributions\MemberArrears;
use App\Domain\Groups\Models\Membership;

final readonly class GridRow
{
    /**
     * @param  list<GridCell>  $cells  one per column of the grid
     */
    public function __construct(
        public Membership $member,
        public MemberArrears $standing,
        public array $cells,
    ) {}
}
