<?php

declare(strict_types=1);

namespace App\Domain\Payments\Policies;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;

/**
 * Reconciliation is the officials' work (SPEC §1, §10): they see the issues, ask for a run and propose resolutions.
 * Who may approve is TwoOfficials' rule, not this policy's.
 */
final readonly class ReconciliationIssuePolicy
{
    public function __construct(private CurrentGroup $currentGroup) {}

    public function viewAny(User $user): bool
    {
        $actor = $this->currentGroup->membership();

        return $actor->user_id === $user->getKey() && $actor->isOfficial() && $actor->isActive();
    }
}
