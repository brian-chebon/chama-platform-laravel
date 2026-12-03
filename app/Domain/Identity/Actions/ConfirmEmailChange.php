<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Email\ConfirmationLink;
use App\Domain\Identity\Email\EmailLinkState;
use App\Domain\Identity\Exceptions\EmailChangeRefused;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Finishes an email change when the person opens the link sent to the new address (SPEC §12): the pending address
 * becomes their verified `email`. The caller checks the link's signature and expiry first.
 *
 * Opening a link twice is fine (the second time changes nothing). If two people asked for the same address, the
 * first to confirm gets it; the unique index on `users.email` settles a race between them.
 */
final readonly class ConfirmEmailChange
{
    public function state(User $user, string $hash): EmailLinkState
    {
        return match (true) {
            ConfirmationLink::matches($user->pending_email, $hash) => $this->belongsToSomeoneElse($user, (string) $user->pending_email)
                ? EmailLinkState::Taken
                : EmailLinkState::Ready,
            ConfirmationLink::matches($user->email, $hash) && $user->hasVerifiedEmail() => EmailLinkState::Confirmed,
            default => EmailLinkState::Outdated,
        };
    }

    public function handle(User $user, string $hash): void
    {
        try {
            DB::transaction(function () use ($user, $hash): void {
                $locked = User::query()->lockForUpdate()->whereKey($user->getKey())->firstOrFail();

                match ($this->state($locked, $hash)) {
                    EmailLinkState::Ready => $locked->forceFill([
                        'email' => $locked->pending_email,
                        'email_verified_at' => now(),
                        'pending_email' => null,
                    ])->save(),
                    EmailLinkState::Confirmed => null,
                    EmailLinkState::Taken => throw EmailChangeRefused::taken(),
                    EmailLinkState::Outdated => throw EmailChangeRefused::linkOutdated(),
                };
            });
        } catch (UniqueConstraintViolationException) {
            throw EmailChangeRefused::taken();
        }

        $user->refresh();
    }

    private function belongsToSomeoneElse(User $user, string $email): bool
    {
        return User::query()->where('email', $email)->whereKeyNot($user->getKey())->exists();
    }
}
