<?php

declare(strict_types=1);

namespace App\Domain\Realtime\Channels;

use App\Models\User;

/**
 * `private-user.{id}`: one person's own messages (their inbox, their M-Pesa prompts). Nobody else may listen.
 */
final class UserChannel
{
    public function join(User $user, string $userId): bool
    {
        return (string) $user->getKey() === $userId;
    }
}
