<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fines;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Fines\Actions\PayFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\FineResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Fines')]
final class FinePaymentController extends Controller
{
    #[Endpoint('Record a fine payment', 'The treasurer only. Part payments are fine; the fine is `paid` when nothing is left. More than is owed is a 422 `domain_rule`.')]
    #[BodyParam('amount_minor', 'integer', 'Integer cents, at most what is still owed.', example: 10000)]
    #[BodyParam('method', 'string', '`cash` or `mpesa`.', example: 'cash')]
    #[BodyParam('received_on', 'string', 'Y-m-d, today or earlier.', example: '2026-04-10')]
    #[ResponseFromFile('docs/api/responses/fines.payment.json', 201)]
    public function store(Request $request, Fine $fine, CurrentGroup $currentGroup, PayFine $pay): JsonResponse
    {
        Gate::authorize('pay', $fine);
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'received_on' => ['required', 'date_format:Y-m-d'],
        ]);

        $pay->handle(
            $fine,
            Money::ofMinor((int) $data['amount_minor']),
            PaymentMethod::from((string) $data['method']),
            CarbonImmutable::parse((string) $data['received_on'], $currentGroup->get()->timezone),
            $currentGroup->membership(),
        );

        return new FineResource($fine->refresh()->load(FineController::DETAIL))->response()->setStatusCode(201);
    }
}
