<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Actions\RequestEmailChange;
use App\Domain\Identity\Exceptions\TooManyEmailChanges;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * POST /settings/profile/email/resend: mails the link for the pending address again, for when the first one expired
 * or went missing (SPEC §12). It counts toward the same hourly allowance as asking for a new address.
 */
final class ResendEmailLinkController extends Controller
{
    public function __invoke(Request $request, RequestEmailChange $emails): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pending = $user->pending_email;

        if ($pending === null) {
            return to_route('profile.edit');
        }

        try {
            $emails->handle($user, $pending);
        } catch (TooManyEmailChanges $e) {
            throw ValidationException::withMessages(['email' => __($e->getMessage(), ['minutes' => $e->minutes()])]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We sent a new link to :email.', ['email' => $pending])]);

        return to_route('profile.edit');
    }
}
