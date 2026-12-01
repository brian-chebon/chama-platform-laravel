<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Demo\DemoMode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * PUT /locale: switches the web app between English and Kiswahili. A signed-in person's choice is saved on their
 * account, so texts and statements use it too; a guest's lasts for the session. The shared demo logins keep theirs in
 * the session only, so one visitor's switch doesn't change the language for everyone after them.
 */
final class LocaleController extends Controller
{
    public function __invoke(Request $request, DemoMode $demo): RedirectResponse
    {
        $validated = $request->validate(['locale' => ['required', Rule::in(SetLocale::SUPPORTED)]]);
        $locale = (string) $validated['locale'];

        $user = $request->user();

        if ($user instanceof User && ! $demo->isDemoLogin($user)) {
            $user->forceFill(['locale' => $locale])->save();
        }

        $request->session()->put('locale', $locale);

        return back();
    }
}
