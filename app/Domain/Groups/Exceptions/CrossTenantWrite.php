<?php

declare(strict_types=1);

namespace App\Domain\Groups\Exceptions;

use LogicException;

final class CrossTenantWrite extends LogicException
{
    public static function forModel(string $model, string $groupId, string $currentGroupId): self
    {
        return new self("Refusing to save {$model} for group {$groupId} while the current group is {$currentGroupId}.");
    }
}
