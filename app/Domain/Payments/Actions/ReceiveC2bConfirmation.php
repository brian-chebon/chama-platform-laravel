<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Payments\Jobs\ProcessC2bConfirmation;
use App\Models\MpesaCallback;

/**
 * The C2B confirmation URL's inbox: store the body, queue the work, answer at once (SPEC §10, ADR 0008 and 0010).
 */
final readonly class ReceiveC2bConfirmation
{
    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function handle(array $payload, ?string $ipAddress): MpesaCallback
    {
        $callback = MpesaCallback::query()->create([
            'kind' => MpesaCallback::KIND_C2B,
            'payload' => $payload,
            'ip_address' => $ipAddress,
        ]);

        dispatch(new ProcessC2bConfirmation($callback->getKey()));

        return $callback;
    }
}
