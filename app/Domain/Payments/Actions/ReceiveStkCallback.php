<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Payments\Jobs\ProcessStkCallback;
use App\Models\MpesaCallback;

/**
 * Keeps a callback body and queues the work (SPEC §10): Safaricom gets its answer in milliseconds, whatever the work
 * then finds.
 */
final readonly class ReceiveStkCallback
{
    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function handle(array $payload, ?string $ipAddress): MpesaCallback
    {
        $checkoutRequestId = $payload['Body']['stkCallback']['CheckoutRequestID'] ?? null;

        $callback = MpesaCallback::query()->create([
            'kind' => MpesaCallback::KIND_STK,
            'checkout_request_id' => is_string($checkoutRequestId) ? mb_substr($checkoutRequestId, 0, 64) : null,
            'payload' => $payload,
            'ip_address' => $ipAddress,
        ]);

        dispatch(new ProcessStkCallback($callback->getKey()));

        return $callback;
    }
}
