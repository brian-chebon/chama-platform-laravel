<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\Actions\IssueDeviceToken;
use App\Domain\Identity\Otp\OtpBroker;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\VerifyOtpRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\Unauthenticated;

/**
 * POST /api/v1/auth/otp/verify: swaps a sign-in code for a 30-day device token (SPEC §12).
 *
 * Every failure gets the same answer, so it says nothing about whether the number is registered.
 */
#[Group('Signing in')]
final class VerifyOtpController extends Controller
{
    #[Unauthenticated]
    #[Endpoint('Swap a code for a token', 'Returns a token for this device, valid for 30 days, and records the device. Every failure gets the same 422, which says nothing about whether the number is registered. A code allows 5 tries.')]
    #[ResponseFromFile('docs/api/responses/auth.otp.verify.json')]
    #[ResponseFromFile('docs/api/responses/errors.validation.json', 422, description: 'Wrong or expired code')]
    public function __invoke(VerifyOtpRequest $request, OtpBroker $otp, IssueDeviceToken $issueToken): JsonResponse
    {
        $user = $otp->verify($request->phone(), $request->code());

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'code' => 'That code is wrong or has expired. Ask for a new one.',
            ]);
        }

        $token = $issueToken->handle($user, $request->deviceName(), $request->platform());

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
                'abilities' => $token->accessToken->abilities,
                'user' => new UserResource($user),
            ],
        ]);
    }
}
