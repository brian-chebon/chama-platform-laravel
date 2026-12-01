<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Exceptions;

use LogicException;

final class ImmutableLedgerRecord extends LogicException
{
    public static function for(string $model): self
    {
        return new self("{$model} rows are immutable. Fix mistakes with a reversing entry (LedgerService::reverse()).");
    }
}
