<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\Otp\OtpBroker;
use App\Domain\Identity\Otp\TooManyOtpRequests;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SendOtpRequest;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\Unauthenticated;

/**
 * POST /api/v1/auth/otp/request: texts a sign-in code (SPEC §12).
 *
 * Always 202 for a well-formed number, whether or not anyone has it, so the endpoint can't be used to find members.
 */
#[Group('Signing in')]
final class RequestOtpController extends Controller
{
    #[Unauthenticated]
    #[Endpoint('Text me a sign-in code', 'Texts a six-digit code if the number belongs to a member. The answer is the same 202 either way, so this can\'t be used to find out who is a member. A number gets at most 3 codes per 10 minutes, and an IP 10 requests a minute; past that, 429 with Retry-After.')]
    #[ResponseFromFile('docs/api/responses/auth.otp.request.json', 202)]
    public function __invoke(SendOtpRequest $request, OtpBroker $otp): JsonResponse
    {
        try {
            $otp->send($request->phone());
        } catch (TooManyOtpRequests $e) {
            throw new ThrottleRequestsException($e->getMessage(), headers: ['Retry-After' => $e->retryAfterSeconds]);
        }

        return response()->json([
            'data' => [
                'message' => 'If this number belongs to a member, a code is on its way.',
                'expires_in' => OtpBroker::TTL_SECONDS,
            ],
        ], 202);
    }
}
