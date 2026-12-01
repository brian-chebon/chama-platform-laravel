<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Policies;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;

/**
 * Who may set up contribution schedules in the current group: the chairperson (group settings, SPEC §1) and the
 * treasurer, who runs the contributions.
 */
final readonly class ContributionSchedulePolicy
{
    public function __construct(private CurrentGroup $currentGroup) {}

    public function create(User $user): bool
    {
        $actor = $this->currentGroup->membership();

        return $actor->user_id === $user->getKey()
            && in_array($actor->role, [MembershipRole::Chairperson, MembershipRole::Treasurer], true);
    }
}
