<?php

declare(strict_types=1);

namespace App\Domain\Identity\Email;

use App\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;

/**
 * The link mailed to an address a person wants to add (SPEC §12). It is signed and expires, and it names the address
 * by hash, so asking for a different address makes every older link stop working.
 */
final readonly class ConfirmationLink
{
    public function __construct(private UrlGenerator $url, private Repository $config) {}

    public function for(User $user, string $email): string
    {
        return $this->url->temporarySignedRoute(
            'email-change.show',
            now()->addMinutes($this->lifetimeMinutes()),
            ['user' => $user->getKey(), 'hash' => self::hash($email)],
        );
    }

    public function lifetimeMinutes(): int
    {
        return (int) $this->config->get('auth.verification.expire', 60);
    }

    public static function hash(string $email): string
    {
        return hash('sha256', $email);
    }

    public static function matches(?string $email, string $hash): bool
    {
        return $email !== null && hash_equals(self::hash($email), $hash);
    }
}
