<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Fines;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Fines\Actions\PayFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FinePayment;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class FinePaymentController extends FineStepController
{
    public function store(Request $request, Fine $fine, PayFine $pay): RedirectResponse
    {
        Gate::authorize('pay', $fine);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'received_on' => ['required', 'date_format:Y-m-d'],
            'idempotency_key' => ['required', 'string', 'size:26'],
        ]);

        return $this->step(fn (): FinePayment => $pay->handle(
            $fine,
            Money::parse((string) $data['amount']),
            PaymentMethod::from((string) $data['method']),
            CarbonImmutable::parse((string) $data['received_on'], $this->currentGroup->get()->timezone),
            $this->currentGroup->membership(),
            'web:'.$data['idempotency_key'],
        ), __('Payment recorded.'));
    }
}
