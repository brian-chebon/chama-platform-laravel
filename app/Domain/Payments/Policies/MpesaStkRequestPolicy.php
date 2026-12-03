<?php

declare(strict_types=1);

namespace App\Domain\Payments\Policies;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Models\User;

final readonly class MpesaStkRequestPolicy
{
    public function __construct(private CurrentGroup $currentGroup) {}

    /** A member sees their own prompts; officials see everyone's, as with contributions. */
    public function view(User $user, MpesaStkRequest $request): bool
    {
        $actor = $this->currentGroup->membership();

        return $actor->user_id === $user->getKey()
            && ($actor->isOfficial() || $request->member_id === $actor->getKey());
    }
}
