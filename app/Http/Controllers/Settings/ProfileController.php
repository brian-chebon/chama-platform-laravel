<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Actions\RequestEmailChange;
use App\Domain\Identity\CloseAccount;
use App\Domain\Identity\Exceptions\AccountCannotClose;
use App\Domain\Identity\Exceptions\TooManyEmailChanges;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     *
     * A new email goes through the same confirmation as in the app (SPEC §12): it waits in `pending_email` until the
     * link sent to it is opened, so a typo can't lock the person out or receive their password resets. Putting the
     * current address back cancels the change.
     */
    public function update(ProfileUpdateRequest $request, RequestEmailChange $emails): RedirectResponse
    {
        $user = $request->user();
        $email = $request->email();
        // The form shows the pending address, so saving a new name doesn't mail it again (there's a resend button).
        $asked = $email !== $user->email && $email !== $user->pending_email;

        $user->forceFill(['name' => $request->string('name')->toString()]);

        if ($email === $user->email) {
            $user->pending_email = null;
        } elseif ($asked) {
            // Refused as a whole, so a name typed in the same form isn't saved without the email.
            try {
                $emails->handle($user, $email);
            } catch (TooManyEmailChanges $e) {
                throw ValidationException::withMessages(['email' => __($e->getMessage(), ['minutes' => $e->minutes()])]);
            }
        }

        $user->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => $asked
            ? __('Profile updated. Open the link we sent to :email to start using it.', ['email' => $email])
            : __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, CloseAccount $closeAccount): RedirectResponse
    {
        $user = $request->user();

        try {
            $closeAccount->ensureCanClose($user);
        } catch (AccountCannotClose $e) {
            return back()->withErrors(['account' => $e->getMessage()]);
        }

        // Signing out first: signing out after would save the user again (it renews the remember token).
        Auth::logout();
        $closeAccount->handle($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
