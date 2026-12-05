<?php

declare(strict_types=1);

namespace App\Domain\Fines\Policies;

use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;

/**
 * Fines (SPEC §1, §6): a member sees their own; officials see everyone's, charge them by hand and ask for waivers
 * (a second official decides, in TwoOfficials); only the treasurer records money; the chairperson or the treasurer
 * sets the rules, which every member may read.
 */
final readonly class FinePolicy
{
    public function __construct(private CurrentGroup $currentGroup) {}

    public function viewAny(User $user): bool
    {
        return $this->me($user) instanceof Membership;
    }

    public function view(User $user, Fine $fine): bool
    {
        $me = $this->me($user);

        return $me instanceof Membership && ($me->isOfficial() || $fine->member_id === $me->getKey());
    }

    public function viewAll(User $user): bool
    {
        return $this->me($user)?->isOfficial() ?? false;
    }

    public function create(User $user): bool
    {
        $me = $this->me($user);

        return $me instanceof Membership && $me->isOfficial() && $me->isActive();
    }

    public function waive(User $user): bool
    {
        return $this->create($user);
    }

    public function pay(User $user): bool
    {
        $me = $this->me($user);

        return $me instanceof Membership && $me->role === MembershipRole::Treasurer && $me->isActive();
    }

    public function manageRules(User $user): bool
    {
        $me = $this->me($user);

        return $me instanceof Membership && $me->isActive() && in_array($me->role, [MembershipRole::Chairperson, MembershipRole::Treasurer], true);
    }

    private function me(User $user): ?Membership
    {
        $me = $this->currentGroup->membership();

        return $me->user_id === $user->getKey() ? $me : null;
    }
}
