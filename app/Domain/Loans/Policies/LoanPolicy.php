<?php

declare(strict_types=1);

namespace App\Domain\Loans\Policies;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Models\Loan;
use App\Models\User;

/**
 * Who may do what with loans in the current group (SPEC §1, §7). A loan is seen by its borrower, its guarantors and
 * the officials. Money moves through the treasurer. Who may approve is TwoOfficials' rule, not this policy's.
 */
final readonly class LoanPolicy
{
    public function __construct(private CurrentGroup $currentGroup) {}

    public function viewAny(User $user): bool
    {
        return $this->me($user) instanceof Membership;
    }

    public function view(User $user, Loan $loan): bool
    {
        $me = $this->me($user);

        return $me instanceof Membership
            && ($me->isOfficial() || $loan->member_id === $me->getKey() || $loan->guarantors()->where('guarantor_id', $me->getKey())->exists());
    }

    /**
     * Applying for yourself; officials may also fill in an application for another member.
     */
    public function create(User $user): bool
    {
        return $this->me($user)?->isActive() ?? false;
    }

    public function applyForOthers(User $user): bool
    {
        $me = $this->me($user);

        return $me instanceof Membership && $me->isOfficial() && $me->isActive();
    }

    /**
     * Submitting or withdrawing: the borrower or an official.
     */
    public function update(User $user, Loan $loan): bool
    {
        $me = $this->me($user);

        return $me instanceof Membership && ($loan->member_id === $me->getKey() || $me->isOfficial());
    }

    public function guarantee(User $user, Loan $loan): bool
    {
        $me = $this->me($user);

        return $me instanceof Membership && $loan->guarantors()->where('guarantor_id', $me->getKey())->exists();
    }

    /**
     * Recommending, approving or rejecting: any official; TwoOfficials and the actions keep the maker, the checker and
     * the borrower apart.
     */
    public function decide(User $user): bool
    {
        return $this->me($user)?->isOfficial() ?? false;
    }

    /**
     * Paying out and recording repayments: the treasurer, who holds the cash and the paybill.
     */
    public function handleMoney(User $user): bool
    {
        return $this->me($user)?->role === MembershipRole::Treasurer;
    }

    private function me(User $user): ?Membership
    {
        $me = $this->currentGroup->membership();

        return $me->user_id === $user->getKey() ? $me : null;
    }
}
