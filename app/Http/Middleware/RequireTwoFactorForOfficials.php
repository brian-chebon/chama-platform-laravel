<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\TwoFactorRequirement;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends an official without 2FA to the security settings page, where they can turn it on (SPEC §12). The settings
 * routes don't use this middleware, so there is no redirect loop. JSON requests get a 403 instead of a redirect.
 */
final readonly class RequireTwoFactorForOfficials
{
    public function __construct(private TwoFactorRequirement $requirement) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $this->requirement->isUnmetBy($user instanceof User ? $user : null)) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403, 'Officials must turn on two-factor authentication.');

        return to_route('security.edit');
    }
}
