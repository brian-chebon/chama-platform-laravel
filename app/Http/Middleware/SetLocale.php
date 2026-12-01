<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks English or Kiswahili for the web app (SPEC §16): the signed-in person's choice, else the one a guest picked
 * this session, else the app default.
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
        $locale = $user instanceof User ? $user->locale : ($request->hasSession() ? $request->session()->get('locale') : null);

        if (in_array($locale, self::SUPPORTED, true)) {
            App::setLocale($locale);
        }

        return $next($request);
    }
}
