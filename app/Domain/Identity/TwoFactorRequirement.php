<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Demo\DemoMode;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Models\User;

/**
 * Officials must use two-factor authentication on the web (SPEC §1, §12): anyone who is a treasurer, secretary or
 * chairperson in a group they're active in.
 *
 * The shared demo logins are exempt. ProtectDemoLogins stops anyone turning 2FA on for them, so that the next visitor
 * can still sign in; without the exemption the demo treasurer could never get past the requirement.
 */
final readonly class TwoFactorRequirement
{
    public function __construct(private DemoMode $demo) {}

    /**
     * True when this person must turn on 2FA before using the app's pages.
     */
    public function isUnmetBy(?User $user): bool
    {
        if (! $user instanceof User || $user->two_factor_confirmed_at !== null || $this->demo->isDemoLogin($user)) {
            return false;
        }

        return $user->memberships()
            ->where('status', MembershipStatus::Active)
            ->whereIn('role', MembershipRole::officials())
            ->exists();
    }
}
