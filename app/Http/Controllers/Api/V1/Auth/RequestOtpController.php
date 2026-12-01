<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\Otp\OtpBroker;
use App\Domain\Identity\Otp\TooManyOtpRequests;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SendOtpRequest;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/auth/otp/request: texts a sign-in code (SPEC §12).
 *
 * Always 202 for a well-formed number, whether or not anyone has it, so the endpoint can't be used to find members.
 */
final class RequestOtpController extends Controller
{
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
