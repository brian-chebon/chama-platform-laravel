<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDeviceRequest;
use App\Http\Resources\V1\DeviceResource;
use App\Models\Device;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response as DocResponse;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * The person's signed-in devices (SPEC §12, §13): list them, register the current one for push, revoke any of them.
 *
 * The list is newest sign-in first; expired tokens are left out (the scheduler prunes them).
 */
#[Group('Devices')]
final class DeviceController extends Controller
{
    #[Endpoint('List my devices', 'Newest sign-in first. `current` marks the device making this request. Expired sign-ins are left out.')]
    #[ResponseFromFile('docs/api/responses/devices.index.json')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $tokens = PersonalAccessToken::query()
            ->whereMorphedTo('tokenable', $this->user($request))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->with('device')
            ->latest('id')
            ->get();

        return DeviceResource::collection($tokens);
    }

    /**
     * Registers the FCM token of the device making the request. If the same FCM token was on an older sign-in (the
     * person signed in again on the same phone), it moves here, so the phone never gets a push twice.
     */
    #[Endpoint('Register this device for push', 'Saves the FCM token on the sign-in making this request. If an older sign-in on the same phone had the token, it moves here, so the phone never gets a push twice.')]
    #[ResponseFromFile('docs/api/responses/devices.store.json')]
    public function store(StoreDeviceRequest $request): DeviceResource
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            throw new AuthorizationException('Push registration needs a token from the app sign-in.');
        }

        DB::transaction(function () use ($request, $token): void {
            Device::query()
                ->where('fcm_token', $request->fcmToken())
                ->where('personal_access_token_id', '!=', $token->getKey())
                ->update(['fcm_token' => null]);

            Device::query()->updateOrCreate(
                ['personal_access_token_id' => $token->getKey()],
                [
                    'user_id' => $this->user($request)->getKey(),
                    'platform' => $request->platform(),
                    'fcm_token' => $request->fcmToken(),
                ],
            );
        });

        return new DeviceResource($token->load('device'));
    }

    /**
     * Revokes one of the person's own devices. Anyone else's is a 404.
     */
    #[Endpoint('Sign out a device', 'Revokes one of your own devices. Anyone else\'s is a 404.')]
    #[DocResponse(status: 204)]
    public function destroy(Request $request, int $token): Response
    {
        PersonalAccessToken::query()
            ->whereMorphedTo('tokenable', $this->user($request))
            ->whereKey($token)
            ->firstOrFail()
            ->delete();

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
