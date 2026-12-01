<?php

declare(strict_types=1);

namespace App\Domain\Groups\Actions;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * The invited person accepts or declines. Only their own pending invites can be answered; anything else is not found.
 *
 * A declined invite becomes `exited` rather than being deleted, so its member number is never handed out again.
 */
final readonly class RespondToInvite
{
    public function accept(User $user, string $inviteId): Membership
    {
        $invite = $this->pendingInvite($user, $inviteId);

        $invite->update([
            'status' => MembershipStatus::Active,
            'joined_at' => CarbonImmutable::now($invite->group->timezone)->toDateString(),
        ]);

        return $invite;
    }

    public function decline(User $user, string $inviteId): void
    {
        $this->pendingInvite($user, $inviteId)->update(['status' => MembershipStatus::Exited]);
    }

    /**
     * @throws ModelNotFoundException<Membership>
     */
    private function pendingInvite(User $user, string $inviteId): Membership
    {
        return $user->memberships()
            ->with('group')
            ->whereKey($inviteId)
            ->where('status', MembershipStatus::Invited)
            ->firstOrFail();
    }
}
