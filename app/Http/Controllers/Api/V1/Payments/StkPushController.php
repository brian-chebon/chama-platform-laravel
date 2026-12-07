<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Payments\Actions\RequestStkPush;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StkPushRequest;
use App\Http\Resources\V1\PaymentResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Header;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Payments')]
final class StkPushController extends Controller
{
    #[Endpoint('Pay by M-Pesa', 'Sends an M-Pesa Express prompt to your phone for a contribution (`schedule_id`), one of your fines (`fine_id`) or a repayment on your loan (`loan_id`): exactly one of the three, and for a fine or loan no more than is owed on it. Answers 202 at once with the payment, `pending`. Type your PIN on the phone, then poll the payment until it is `paid` or `failed`. One prompt at a time; 10 an hour. 503 `payment_gateway_unavailable` when Safaricom can\'t be reached. Send an `Idempotency-Key` (8 to 64 letters, digits, `-` or `_`; a ULID works) and a retry with the same key answers the first payment again, with `Idempotent-Replayed: true`, instead of a second prompt; the same key for a different target or amount is a 422 `idempotency_conflict`.')]
    #[Header('Idempotency-Key', '01JE6Q4M2Z0000000000000950')]
    #[ResponseFromFile('docs/api/responses/payments.stk.json', 202)]
    public function __invoke(StkPushRequest $request, CurrentGroup $currentGroup, RequestStkPush $push): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $phone = $request->phone() ?? PhoneNumber::tryParse((string) $user->phone);

        if (! $phone instanceof PhoneNumber) {
            throw ValidationException::withMessages(['phone' => __('Say which phone should get the prompt.')]);
        }

        $payment = $push->prompt($currentGroup->membership(), $request->target(), $request->amount(), $phone, $user, $request->idempotencyKey());
        $payment->load(['schedule', 'fine', 'loan', 'member.user']);
        $response = new PaymentResource($payment)->response()->setStatusCode(202);

        return $payment->wasRecentlyCreated ? $response : $response->header('Idempotent-Replayed', 'true');
    }
}
