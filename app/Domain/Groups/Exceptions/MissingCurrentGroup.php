<?php

declare(strict_types=1);

namespace App\Domain\Groups\Exceptions;

use RuntimeException;

/**
 * Thrown when tenant data is read or written with no current group. Tenancy fails closed: there is no "all groups" mode.
 */
final class MissingCurrentGroup extends RuntimeException
{
    public static function forModel(string $model): self
    {
        return new self("No current group is set, so {$model} cannot be queried or saved. Set one with CurrentGroup.");
    }
}
