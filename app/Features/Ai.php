<?php

declare(strict_types=1);

namespace App\Features;

use App\Domain\Groups\Models\Group;

/**
 * Pennant flag `ai` (SPEC §20), per group: whether its officials may use the AI features. A group starts with
 * AI_ENABLED_BY_DEFAULT and is switched with `php artisan ai:switch {group} on|off`.
 */
final class Ai
{
    public string $name = 'ai';

    public function resolve(): bool
    {
        return (bool) config('ai.enabled_by_default');
    }
}
