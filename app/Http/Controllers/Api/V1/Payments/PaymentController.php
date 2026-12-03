<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Domain\Payments\Models\MpesaStkRequest;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PaymentResource;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\UrlParam;

#[Group('Payments')]
final class PaymentController extends Controller
{
    #[Endpoint('Show a payment', 'Where an M-Pesa prompt stands: `pending`, `paid` (with the receipt and the contribution it became) or `failed` (with Safaricom\'s reason, such as "Request cancelled by user"). Members see their own; officials see everyone\'s. Anyone else gets 404.')]
    #[UrlParam('payment', 'string', 'The payment ID from Pay by M-Pesa.', example: '01je6q4m2z0000000000000030')]
    #[ResponseFromFile('docs/api/responses/payments.show.json')]
    public function show(MpesaStkRequest $payment): PaymentResource
    {
        abort_unless(Gate::allows('view', $payment), 404);

        return new PaymentResource($payment->load(['schedule', 'member.user']));
    }
}
