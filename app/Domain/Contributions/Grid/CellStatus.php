<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Grid;

/**
 * How far a member's payments cover one period of the grid.
 */
enum CellStatus: string
{
    case Paid = 'paid';

    /** Some of the period's amount is covered, not all. */
    case Part = 'part';

    case Unpaid = 'unpaid';

    /** Nothing was expected: the member joined after the due date, or owes nothing on this schedule. */
    case None = 'none';
}
