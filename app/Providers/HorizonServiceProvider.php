<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * The Horizon dashboard at /horizon (SPEC §17): super-admins with 2FA only, in every environment.
 */
final class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Horizon's stock check also lets anyone in when APP_ENV is local, which would open the dashboard to the internet
     * if a server were ever started with the wrong environment. Here only the gate decides.
     */
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(fn (Request $request): bool => Gate::check('viewHorizon', [$request->user()]));
    }

    /**
     * The dashboard shows job payloads and can retry or delete jobs, so it needs the operator's flag and 2FA.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user instanceof User
            && $user->is_super_admin
            && $user->hasEnabledTwoFactorAuthentication());
    }
}
