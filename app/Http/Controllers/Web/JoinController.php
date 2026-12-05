<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Groups\Models\Membership;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GET /join/{invite}: the link in an invite's text (app SPEC §3.11). On an Android phone with the app, App Links open
 * the app instead and this never loads. Here, it says to get the app and sign in with the number the text came to.
 *
 * The page names no group and no person, and looks the same for any code, so a forwarded or guessed link reveals
 * nothing. It only uses the invitee's language when the visitor hasn't picked one.
 */
final class JoinController extends Controller
{
    public function __invoke(Request $request, string $invite): Response
    {
        $locale = Membership::query()->withoutGlobalScopes()->whereKey($invite)->with('user')->first()?->user?->locale;

        if ($request->user() === null && ! $request->session()->has('locale') && in_array($locale, SetLocale::SUPPORTED, true)) {
            App::setLocale($locale);
            // The shared props were built before this ran.
            Inertia::share('locale', $locale);
        }

        return Inertia::render('auth/join', [
            'storeUrl' => config('services.android.store_url'),
        ]);
    }
}
