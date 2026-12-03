<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Email\ConfirmationLink;
use App\Domain\Identity\Exceptions\EmailChangeRefused;
use App\Domain\Identity\Exceptions\TooManyEmailChanges;
use App\Domain\Identity\Notifications\ConfirmEmailAddress;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Starts adding or changing a person's email (SPEC §12). The address waits in `pending_email` and a link goes to it;
 * `email` changes only when the link is opened, because password reset trusts `email`. A typo, or someone else's
 * address, never gets a reset link.
 *
 * It doesn't say whether another account already uses the address: that would let anyone with the app test which
 * emails are registered. The owner of the address finds out when they open the link.
 *
 * Each request mails an address the caller chose, so a person gets 5 an hour, counted here so that the app and the web
 * profile page share one allowance.
 */
final readonly class RequestEmailChange
{
    public const int MAX_PER_HOUR = 5;

    public function __construct(private ConfirmationLink $link) {}

    /**
     * @throws EmailChangeRefused
     * @throws TooManyEmailChanges
     */
    public function handle(User $user, string $email): void
    {
        $email = Str::lower(trim($email));

        if ($email === $user->email && $user->hasVerifiedEmail()) {
            throw EmailChangeRefused::alreadyYours();
        }

        $key = "email-change:{$user->getKey()}";

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            throw new TooManyEmailChanges(RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, 3600);

        // A new request replaces the old one, so a link to an address the person has moved on from stops working.
        $user->forceFill(['pending_email' => $email])->save();

        Notification::route('mail', $email)->notify(
            new ConfirmEmailAddress($user->name, $this->link->for($user, $email), $this->link->lifetimeMinutes())
                ->locale($user->locale),
        );
    }
}
