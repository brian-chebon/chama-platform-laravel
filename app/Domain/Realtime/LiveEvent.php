<?php

declare(strict_types=1);

namespace App\Domain\Realtime;

use App\Domain\Shared\QueueName;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A live update (SPEC §15), sent through Notifier::live() so seeding and imports stay quiet.
 *
 * - Sent only after the change that caused it is committed: a rolled-back payment never shows as paid.
 * - Queued with the other messages, so a slow Reverb never holds up a request or an M-Pesa callback.
 * - Named by its class (`.MeetingUpdated` in Echo, `MeetingUpdated` over the Pusher protocol).
 * - Carries plain values, not models: a queued model would be loaded outside its group's tenancy.
 */
abstract class LiveEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use InteractsWithSockets;

    /**
     * @return list<PrivateChannel>
     */
    abstract public function broadcastOn(): array;

    /**
     * @return array<string, mixed>
     */
    abstract public function broadcastWith(): array;

    public function broadcastAs(): string
    {
        return class_basename(static::class);
    }

    public function broadcastQueue(): string
    {
        return QueueName::Notifications->value;
    }
}
