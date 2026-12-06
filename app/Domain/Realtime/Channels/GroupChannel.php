<?php

declare(strict_types=1);

namespace App\Domain\Realtime\Channels;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Models\User;

/**
 * `private-group.{id}`: changes in one group, for its active members. The events on it carry ids and counts only, never
 * what a member may not see (another member's loan, the attendance list), because every member listens; clients
 * fetch the details through the API or the page, where the policies apply.
 */
final class GroupChannel
{
    public function join(User $user, string $groupId): bool
    {
        return $user->memberships()
            ->where('group_id', $groupId)
            ->where('status', MembershipStatus::Active)
            ->exists();
    }
}
