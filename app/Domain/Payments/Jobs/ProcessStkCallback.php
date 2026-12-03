<?php

declare(strict_types=1);

namespace App\Domain\Payments\Jobs;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Actions\SettleStkRequest;
use App\Domain\Payments\Gateway\InvalidCallback;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\StkRequestLocator;
use App\Domain\Shared\QueueName;
use App\Models\MpesaCallback;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;

/**
 * Works one stored callback (SPEC §10): read it, find its group and request, settle. Safe to run twice; a processed
 * callback is skipped, and settling is idempotent anyway.
 */
#[Queue(QueueName::Payments)]
#[Tries(5)]
#[Backoff([10, 30, 60, 120])]
final class ProcessStkCallback implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $callbackId) {}

    public function handle(PaymentGateway $gateway, StkRequestLocator $locator, SettleStkRequest $settle, CurrentGroup $currentGroup): void
    {
        $callback = MpesaCallback::query()->find($this->callbackId);

        if (! $callback instanceof MpesaCallback || $callback->processed_at !== null) {
            return;
        }

        try {
            $outcome = $gateway->parseCallback($callback->payload);
        } catch (InvalidCallback $e) {
            Log::warning('M-Pesa callback ignored', ['callback' => $callback->getKey(), 'reason' => $e->getMessage()]);
            $callback->markProcessed('invalid');

            return;
        }

        $group = $locator->groupFor($outcome->checkoutRequestId);

        if (! $group instanceof Group) {
            Log::warning('M-Pesa callback for an unknown request', ['callback' => $callback->getKey(), 'checkout_request_id' => $outcome->checkoutRequestId]);
            $callback->markProcessed('unknown_request');

            return;
        }

        $request = $currentGroup->run($group, fn (): MpesaStkRequest => $settle->handle(
            MpesaStkRequest::query()->where('checkout_request_id', $outcome->checkoutRequestId)->firstOrFail(),
            $outcome,
        ));

        $callback->markProcessed($request->status->value);
    }
}
