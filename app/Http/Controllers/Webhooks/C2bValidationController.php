<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Payments\Actions\ValidateC2bPayment;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/webhooks/c2b/{secret}/validation: Safaricom asks, before a paybill payment goes through, whether to take
 * it (SPEC §10). Daraja refuses URLs containing "mpesa", "safaricom" and similar words, hence "c2b" in the path.
 */
final class C2bValidationController extends Controller
{
    public function __invoke(Request $request, ValidateC2bPayment $validate): JsonResponse
    {
        return response()->json($validate->handle($request->json()->all())->response());
    }
}
