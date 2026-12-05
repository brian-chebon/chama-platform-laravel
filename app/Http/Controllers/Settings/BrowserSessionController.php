<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Settings → Devices and data → "Sign out other browsers" (SPEC §24). Sessions live in Redis, keyed by session id
 * rather than by person, so they can't be listed; instead the password's hash is renewed (the password stays the
 * same), and AuthenticateSession ends every other browser's session at its next request. This browser stays signed in.
 * Phones signed in to the app use tokens, listed and signed out one by one above it.
 */
final class BrowserSessionController extends Controller
{
    use PasswordValidationRules;

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate(['password' => $this->currentPasswordRules()]);

        Auth::logoutOtherDevices($request->string('password')->toString());

        return back()->with('status', __('Signed out of every other browser.'));
    }
}
