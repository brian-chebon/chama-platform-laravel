<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks English or Kiswahili for the web app (SPEC §16): a switch made this session first, then the signed-in person's
 * saved choice, then the app default. Session first, so an explicit switch always wins, and so the shared demo logins
 * (whose saved choice never changes) can still switch.
 */
final class SetLocale
{
    public const array SUPPORTED = ['en', 'sw'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = ($request->hasSession() ? $request->session()->get('locale') : null)
            ?? ($user instanceof User ? $user->locale : null);

        if (in_array($locale, self::SUPPORTED, true)) {
            App::setLocale($locale);
        }

        return $next($request);
    }
}
