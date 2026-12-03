<?php

declare(strict_types=1);

namespace App\Domain\Payments\Jobs;

use App\Domain\Payments\Actions\ReceiveStkCallback;
use App\Domain\Shared\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;

/**
 * The demo's stand-in for Safaricom calling back (FakeGateway). It goes through the same inbox as a real callback.
 */
#[Queue(QueueName::Payments)]
final class DeliverFakeCallback implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public readonly array $payload) {}

    public function handle(ReceiveStkCallback $inbox): void
    {
        $inbox->handle($this->payload, null);
    }
}
