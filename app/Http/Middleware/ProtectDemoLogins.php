<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Demo\DemoMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the shared demo logins usable: nobody can change their password, email, 2FA or passkeys, or delete them
 * (SPEC §25). Everything else, such as recording contributions in the sandbox group, stays open until the nightly
 * reset. Does nothing unless demo mode is on.
 */
final readonly class ProtectDemoLogins
{
    /**
     * Routes that change the signed-in account.
     */
    private const array ACCOUNT_ROUTES = [
        'profile.update',
        'profile.email.resend',
        'profile.destroy',
        'user-password.update',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.regenerate-recovery-codes',
        'passkey.store',
        'passkey.destroy',
        // Renews the password's hash, which would sign every other visitor out of the shared login.
        'browsers.destroy',
    ];

    /**
     * Signed-out routes that act on the account named in the `email` field.
     */
    private const array PASSWORD_RESET_ROUTES = [
        'password.email',
        'password.update',
    ];

    public function __construct(private DemoMode $demo) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->demo->enabled()) {
            return $next($request);
        }

        $route = $request->route()?->getName();

        $locked = (in_array($route, self::ACCOUNT_ROUTES, true) && $this->demo->isDemoLogin($request->user()))
            || (in_array($route, self::PASSWORD_RESET_ROUTES, true) && $this->demo->isDemoEmail($request->string('email')->toString()));

        abort_if($locked, 403, 'The demo logins are shared, so they can\'t be changed.');

        return $next($request);
    }
}
