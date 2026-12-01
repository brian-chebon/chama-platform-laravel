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

/**
 * POST /api/v1/auth/otp/verify: swaps a sign-in code for a 30-day device token (SPEC §12).
 *
 * Every failure gets the same answer, so it says nothing about whether the number is registered.
 */
final class VerifyOtpController extends Controller
{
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
