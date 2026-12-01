<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Policies;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;

/**
 * Who may record contributions in the current group (SPEC §1: the treasurer records cash).
 */
final readonly class ContributionPolicy
{
    public function __construct(private CurrentGroup $currentGroup) {}

    public function record(User $user): bool
    {
        $actor = $this->currentGroup->membership();

        return $actor->user_id === $user->getKey() && $actor->role === MembershipRole::Treasurer;
    }
}
