<?php

declare(strict_types=1);

namespace App\Domain\Payments\Jobs;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Actions\RecordC2bReceipt;
use App\Domain\Payments\C2bGroupLocator;
use App\Domain\Payments\Gateway\C2bPaymentParser;
use App\Domain\Payments\Gateway\InvalidCallback;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Shared\QueueName;
use App\Models\MpesaCallback;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;

/**
 * Works one stored C2B confirmation: read it, find the group by its shortcode, book the receipt. Safe to run twice; a
 * processed confirmation is skipped, and the TransID is unique anyway.
 */
#[Queue(QueueName::Payments)]
#[Tries(5)]
#[Backoff([10, 30, 60, 120])]
final class ProcessC2bConfirmation implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $callbackId) {}

    public function handle(C2bGroupLocator $locator, RecordC2bReceipt $record, CurrentGroup $currentGroup): void
    {
        $callback = MpesaCallback::query()->find($this->callbackId);

        if (! $callback instanceof MpesaCallback || $callback->processed_at !== null) {
            return;
        }

        try {
            $payment = C2bPaymentParser::parse($callback->payload);
        } catch (InvalidCallback $e) {
            Log::warning('C2B confirmation ignored', ['callback' => $callback->getKey(), 'reason' => $e->getMessage()]);
            $callback->markProcessed('invalid');

            return;
        }

        $group = $locator->groupFor($payment->shortcode);

        if (! $group instanceof Group) {
            // Kept for reconciliation: money reached a shortcode no group here has set up.
            Log::warning('C2B confirmation for an unknown shortcode', ['callback' => $callback->getKey(), 'shortcode' => $payment->shortcode]);
            $callback->markProcessed('unknown_shortcode');

            return;
        }

        $receipt = $currentGroup->run($group, fn (): MpesaC2bReceipt => $record->handle($payment));

        $callback->markProcessed($receipt->status->value);
    }
}
