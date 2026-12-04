<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Payments\Actions\ReceiveC2bConfirmation;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/webhooks/c2b/{secret}/confirmation: Safaricom reports a completed paybill or till payment (SPEC §10). It
 * is stored and acknowledged at once; ProcessC2bConfirmation books it.
 */
final class C2bConfirmationController extends Controller
{
    public function __invoke(Request $request, ReceiveC2bConfirmation $inbox): JsonResponse
    {
        $payload = $request->json()->all();

        if ($payload !== []) {
            $inbox->handle($payload, $request->ip());
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Success']);
    }
}
