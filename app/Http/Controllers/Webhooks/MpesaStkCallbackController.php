<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Payments\Actions\ReceiveStkCallback;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/webhooks/mpesa/{secret}/stk: where Safaricom posts M-Pesa Express results (SPEC §10).
 *
 * The secret path segment is the credential, compared in constant time; an optional IP allowlist adds a second
 * check. A wrong secret or IP gets a plain 404, as if nothing were here. Anything else is stored and acknowledged at
 * once: the work happens in ProcessStkCallback, so a slow database never makes Safaricom wait or retry.
 */
final class MpesaStkCallbackController extends Controller
{
    public function __invoke(Request $request, string $secret, ReceiveStkCallback $inbox): JsonResponse
    {
        $expected = config()->string('services.mpesa.callback_secret');
        /** @var list<string> $allowed */
        $allowed = config()->array('services.mpesa.callback_ips');

        if (strlen($expected) < 32 || ! hash_equals($expected, $secret)) {
            throw new NotFoundHttpException;
        }

        if ($allowed !== [] && ! in_array($request->ip(), $allowed, true)) {
            throw new NotFoundHttpException;
        }

        $payload = $request->json()->all();

        if ($payload !== []) {
            $inbox->handle($payload, $request->ip());
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
