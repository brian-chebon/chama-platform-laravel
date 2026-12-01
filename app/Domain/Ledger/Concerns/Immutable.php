<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Concerns;

use App\Domain\Ledger\Exceptions\ImmutableLedgerRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Ledger rows are written once (CLAUDE.md rule 3). Eloquent updates and deletes throw.
 *
 * @mixin Model
 */
trait Immutable
{
    public static function bootImmutable(): void
    {
        static::updating(fn (Model $model): never => throw ImmutableLedgerRecord::for($model::class));
        static::deleting(fn (Model $model): never => throw ImmutableLedgerRecord::for($model::class));
    }
}
