<?php

declare(strict_types=1);

namespace App\Domain\Documents\Policies;

use App\Demo\DemoMode;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;

/**
 * Every member reads the group's documents; officials upload them (SPEC §1, §9). Not the shared demo logins: every
 * visitor could download what one of them uploaded (SPEC §25).
 */
final readonly class DocumentPolicy
{
    public function __construct(private CurrentGroup $currentGroup, private DemoMode $demo) {}

    public function viewAny(User $user): bool
    {
        return $this->currentGroup->membership()->user_id === $user->getKey();
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        $me = $this->currentGroup->membership();

        return $this->viewAny($user) && $me->isOfficial() && $me->isActive() && ! $this->demo->isDemoLogin($user);
    }
}
