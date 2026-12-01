<?php

declare(strict_types=1);

namespace App\Domain\Groups\Policies;

use App\Domain\Groups\Enums\MembershipRole;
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
     * Contact details (the phone number): members see their own; officials see everyone's.
     *
     * The same rule as statements today. It stays a separate ability because the two may diverge, for example if a
     * group lets members see each other's phones.
     */
    public function viewContactDetails(User $user, Membership $member): bool
    {
        return $this->viewStatement($user, $member);
    }

    /**
     * Any official can add members. Only the chairperson can add someone straight into an official role, because
     * officials approve each other's work (maker ≠ checker, SPEC §1).
     */
    public function invite(User $user, MembershipRole $role): bool
    {
        $actor = $this->currentGroup->membership();

        return $actor->user_id === $user->getKey()
            && $actor->isOfficial()
            && ($role === MembershipRole::Member || $actor->role === MembershipRole::Chairperson);
    }
}
