<?php

declare(strict_types=1);

namespace App\Domain\Loans\Policies;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;

/**
 * Every member sees the products on offer; the chairperson and treasurer set them up (SPEC §1, §7).
 */
final readonly class LoanProductPolicy
{
    public function __construct(private CurrentGroup $currentGroup) {}

    public function viewAny(User $user): bool
    {
        return $this->currentGroup->membership()->user_id === $user->getKey();
    }

    public function create(User $user): bool
    {
        $actor = $this->currentGroup->membership();

        return $actor->user_id === $user->getKey()
            && in_array($actor->role, [MembershipRole::Chairperson, MembershipRole::Treasurer], true);
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }
}
