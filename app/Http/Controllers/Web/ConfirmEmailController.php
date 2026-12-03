<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Identity\Actions\ConfirmEmailChange;
use App\Domain\Identity\Exceptions\EmailChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page behind the link mailed to an address someone wants to add (SPEC §12).
 *
 * GET only shows what the link would do, and the button posts back to the same signed URL, so a mail scanner that
 * opens links can't confirm an address for anyone. Nobody needs to be signed in: the signed link proves the visitor
 * reads that inbox. Someone with no password yet goes straight on to choose one, which is no more than a password
 * reset to the address they just proved they own.
 */
final class ConfirmEmailController extends Controller
{
    public function show(Request $request, User $user, string $hash, ConfirmEmailChange $confirm): Response
    {
        $this->useTheirLanguage($request, $user);

        $state = $request->hasValidSignature() ? $confirm->state($user, $hash)->value : 'expired';
        $ready = $state === 'ready';

        return Inertia::render('auth/confirm-email', [
            'state' => $state,
            'email' => $ready ? $user->pending_email : null,
            'needsPassword' => $ready && $user->password === null,
            'confirmUrl' => $ready ? $request->fullUrl() : null,
        ]);
    }

    public function store(Request $request, User $user, string $hash, ConfirmEmailChange $confirm): RedirectResponse
    {
        // An expired or refused link goes back to the page, which says why.
        if (! $request->hasValidSignature()) {
            return redirect()->to($request->fullUrl());
        }

        $this->useTheirLanguage($request, $user);

        try {
            $confirm->handle($user, $hash);
        } catch (EmailChangeRefused) {
            return redirect()->to($request->fullUrl());
        }

        if ($user->password === null) {
            return to_route('password.reset', ['token' => Password::createToken($user), 'email' => $user->email]);
        }

        return to_route('login')->with('status', __('Your email address is confirmed. You can sign in with it.'));
    }

    /**
     * A visitor who hasn't picked a language sees these pages, and the ones after, in the person's own (SPEC §16).
     */
    private function useTheirLanguage(Request $request, User $user): void
    {
        if ($request->user() !== null || $request->session()->has('locale') || ! in_array($user->locale, SetLocale::SUPPORTED, true)) {
            return;
        }

        $request->session()->put('locale', $user->locale);
        App::setLocale($user->locale);
        // The shared props were built before this ran.
        Inertia::share('locale', $user->locale);
    }
}
