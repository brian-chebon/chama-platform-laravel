<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Realtime;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BroadcastAuthRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Broadcast;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * POST /api/v1/broadcasting/auth: signs the app's join of a private channel (SPEC §15), with its Sanctum token. The
 * web does the same at /broadcasting/auth with its session.
 */
#[Group('Live updates')]
final class BroadcastAuthController extends Controller
{
    #[Endpoint('Sign a channel join', 'Answers Reverb\'s channel sign-in for this connection. Only your own user channel and the groups you are active in are signed; anything else is a 403.')]
    #[Response(['auth' => 'chama-reverb-key:4d0f6b1a2c9e3f5d7b8a0c1e2f3a4b5c6d7e8f9a0b1c2d3e4f5a6b7c8d9e0f1a'], description: 'Signed: send it with `pusher:subscribe`')]
    #[Response(['message' => 'This action is unauthorized.'], 403, 'Not your channel, or not a group you are active in')]
    #[Response(['message' => 'Live updates are off.'], 404, 'Live updates are off: keep polling')]
    #[ResponseFromFile('docs/api/responses/errors.unauthenticated.json', 401, description: 'No token, or an expired one')]
    public function __invoke(BroadcastAuthRequest $request): JsonResponse
    {
        abort_if(config('broadcasting.default') !== 'reverb', 404, 'Live updates are off.');

        /** @var array<string, mixed> $signed */
        $signed = Broadcast::auth($request);

        return response()->json($signed);
    }
}
