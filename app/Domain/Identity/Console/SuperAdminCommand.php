<?php

declare(strict_types=1);

namespace App\Domain\Identity\Console;

use App\Demo\DemoMode;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Grants or revokes the operator's flag (SPEC §12, §17). It is only ever set from the server's shell: no web page or
 * API can make someone a super-admin.
 */
#[Description('Make a person a super-admin (Horizon, and the back office later), or take it away')]
#[Signature('users:super-admin {email : The person\'s sign-in email} {--revoke : Take the flag away}')]
final class SuperAdminCommand extends Command
{
    public function handle(DemoMode $demo): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User) {
            $this->error("No one signs in with {$email}.");

            return self::FAILURE;
        }

        $revoke = (bool) $this->option('revoke');

        // The demo logins' password is printed on the login page.
        if (! $revoke && $demo->isDemoLogin($user)) {
            $this->error('The shared demo logins can\'t be super-admins.');

            return self::FAILURE;
        }

        $user->forceFill(['is_super_admin' => ! $revoke])->save();

        if ($revoke) {
            $this->info("{$user->name} is no longer a super-admin.");

            return self::SUCCESS;
        }

        $this->info("{$user->name} is now a super-admin.");

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            $this->warn('They have no two-factor authentication yet, so Horizon stays closed to them until they turn it on.');
        }

        return self::SUCCESS;
    }
}
