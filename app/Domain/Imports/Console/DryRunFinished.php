<?php

declare(strict_types=1);

namespace App\Domain\Imports\Console;

use App\Domain\Imports\LegacyImportReport;
use RuntimeException;

/**
 * Thrown inside the import's transaction to roll a dry run back, carrying what it would have done.
 */
final class DryRunFinished extends RuntimeException
{
    public function __construct(public readonly LegacyImportReport $report)
    {
        parent::__construct('Dry run');
    }
}
