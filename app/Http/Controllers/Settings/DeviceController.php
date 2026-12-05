<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\DeviceResource;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The phones signed in to this account with the app (SPEC §24), and signing one out: a lost phone stops working at
 * once, and stops getting pushes.
 */
final class DeviceController extends Controller
{
    public function index(Request $request): Response
    {
        $tokens = PersonalAccessToken::query()
            ->whereMorphedTo('tokenable', $this->user($request))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->with('device')
            ->latest('id')
            ->get();

        return Inertia::render('settings/devices', ['devices' => DeviceResource::collection($tokens)->resolve($request)]);
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        PersonalAccessToken::query()
            ->whereMorphedTo('tokenable', $this->user($request))
            ->whereKey($token)
            ->firstOrFail()
            ->delete();

        return back()->with('status', __('Signed out of that phone.'));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
