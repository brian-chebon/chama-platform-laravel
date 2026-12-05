<?php

declare(strict_types=1);

namespace App\Domain\Imports;

use App\Domain\Shared\Money;

/**
 * What one run of the legacy import did, for the command to print.
 */
final class LegacyImportReport
{
    public int $newMembers = 0;

    public int $existingMembers = 0;

    public int $newPayments = 0;

    public int $existingPayments = 0;

    public Money $total;

    /** @var list<string> */
    public array $skipped = [];

    /** @var list<string> */
    public array $warnings = [];

    /** @var list<string> */
    public array $loanTypes = [];

    public int $mentors = 0;

    public function __construct()
    {
        $this->total = Money::zero();
    }

    public function skip(string $kind, string $id, string $why): void
    {
        $this->skipped[] = "{$kind} ".($id === '' ? '(blank)' : $id).": {$why}";
    }

    public function warn(string $warning): void
    {
        $this->warnings[] = $warning;
    }
}
