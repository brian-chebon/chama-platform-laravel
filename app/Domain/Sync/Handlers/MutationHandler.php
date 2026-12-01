<?php

declare(strict_types=1);

namespace App\Domain\Sync\Handlers;

use App\Domain\Groups\Models\Membership;
use App\Domain\Sync\Exceptions\RejectedMutation;

/**
 * Applies one type of offline mutation (SPEC §14) inside the current group.
 */
interface MutationHandler
{
    /**
     * @param  array<array-key, mixed>  $payload
     *
     * @throws RejectedMutation
     */
    public function apply(Membership $actor, array $payload, string $idempotencyKey): void;
}
