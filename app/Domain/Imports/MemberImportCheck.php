<?php

declare(strict_types=1);

namespace App\Domain\Imports;

use App\Domain\Identity\PhoneNumber;
use App\Domain\Shared\Money;

/**
 * What {@see MemberImport::check()} made of a file: the rows to import, and what is wrong with the others.
 */
final class MemberImportCheck
{
    /** @var list<array{line: int, name: string, phone: PhoneNumber, savings: Money|null}> */
    public array $rows = [];

    /** @var array<int, string> by line number; 0 is the file as a whole */
    public array $errors = [];

    public function add(int $line, string $name, PhoneNumber $phone, ?Money $savings): void
    {
        $this->rows[] = ['line' => $line, 'name' => $name, 'phone' => $phone, 'savings' => $savings];
    }

    public function fail(int $line, string $error): void
    {
        $this->errors[$line] = $error;
    }

    public function passed(): bool
    {
        return $this->errors === [] && $this->rows !== [];
    }

    public function hasSavings(): bool
    {
        return array_any($this->rows, fn (array $row): bool => $row['savings']?->isPositive() === true);
    }

    public function total(): Money
    {
        $total = Money::zero();
        foreach ($this->rows as $row) {
            $total = $row['savings'] instanceof Money ? $total->plus($row['savings']) : $total;
        }

        return $total;
    }
}
