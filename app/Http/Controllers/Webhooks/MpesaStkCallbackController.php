<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Payments\Actions\ReceiveStkCallback;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/webhooks/mpesa/{secret}/stk: where Safaricom posts M-Pesa Express results (SPEC §10).
 *
 * VerifyMpesaWebhook checks the secret and IP first. Anything else is stored and acknowledged at once: the work happens
 * in ProcessStkCallback, so a slow database never makes Safaricom wait or retry.
 */
final class MpesaStkCallbackController extends Controller
{
    public function __invoke(Request $request, ReceiveStkCallback $inbox): JsonResponse
    {
        $payload = $request->json()->all();

        if ($payload !== []) {
            $inbox->handle($payload, $request->ip());
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
