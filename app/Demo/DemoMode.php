<?php

declare(strict_types=1);

namespace App\Demo;

use App\Models\User;
use Illuminate\Contracts\Config\Repository;

/**
 * Whether this deployment is the public demo, and which accounts are its shared logins (SPEC §25, ADR 0007).
 */
final readonly class DemoMode
{
    public function __construct(private Repository $config) {}

    public function enabled(): bool
    {
        return (bool) $this->config->get('demo.enabled', false);
    }

    public function password(): string
    {
        return (string) $this->config->get('demo.password', 'password');
    }

    /**
     * @return array<string, string> role => email
     */
    public function loginEmails(): array
    {
        /** @var array<string, string> $logins */
        $logins = $this->config->get('demo.logins', []);

        return $logins;
    }

    /**
     * One of the shared demo logins, while demo mode is on. These accounts are locked so the next visitor can still
     * sign in.
     */
    public function isDemoLogin(?User $user): bool
    {
        return $user instanceof User && $this->isDemoEmail($user->email);
    }

    public function isDemoEmail(?string $email): bool
    {
        if (! $this->enabled() || $email === null) {
            return false;
        }

        return in_array(mb_strtolower(trim($email)), array_map(mb_strtolower(...), $this->loginEmails()), true);
    }

    /**
     * What the login page shows: empty unless demo mode is on.
     *
     * @return list<array{role: string, email: string, password: string}>
     */
    public function logins(): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $logins = [];

        foreach ($this->loginEmails() as $role => $email) {
            $logins[] = ['role' => $role, 'email' => $email, 'password' => $this->password()];
        }

        return $logins;
    }
}
