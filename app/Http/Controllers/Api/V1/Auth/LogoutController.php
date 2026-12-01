<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response as DocResponse;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * POST /api/v1/auth/logout: revokes the token this request used, and with it the device's push registration. The
 * person's other devices stay signed in.
 */
#[Group('Signing in')]
final class LogoutController extends Controller
{
    #[Endpoint('Sign out this device', 'Revokes the token this request used, and the device\'s push registration with it. Other devices stay signed in.')]
    #[DocResponse(status: 204)]
    public function __invoke(Request $request): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }
}
