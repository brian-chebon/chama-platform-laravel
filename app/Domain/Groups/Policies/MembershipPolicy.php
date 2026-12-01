<?php

declare(strict_types=1);

namespace App\Domain\Groups\Policies;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;

/**
 * Who may see what about a member, inside the current group. Roles are a column on memberships (ADR 0006).
 */
final readonly class MembershipPolicy
{
    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * Members see their own statement; officials see everyone's.
     */
    public function viewStatement(User $user, Membership $member): bool
    {
        $actor = $this->currentGroup->membership();

        return $actor->user_id === $user->getKey() && ($actor->is($member) || $actor->isOfficial());
    }

    /**
     * Contact details (the phone number) are for officials only.
     */
    public function viewContactDetails(User $user, Membership $member): bool
    {
        $actor = $this->currentGroup->membership();

        return $actor->user_id === $user->getKey() && ($actor->is($member) || $actor->isOfficial());
    }
}
