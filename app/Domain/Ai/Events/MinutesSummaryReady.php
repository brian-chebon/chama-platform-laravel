<?php

declare(strict_types=1);

namespace App\Domain\Ai\Events;

use App\Domain\Ai\Models\MinutesSummary;
use App\Domain\Realtime\LiveEvent;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * The summary an official asked for has finished (ready, refused or failed), on their own channel: the page or the
 * app fetches it (ADR 0013). Officials only, so never on the group channel.
 */
final class MinutesSummaryReady extends LiveEvent
{
    public readonly string $meetingId;

    public readonly string $status;

    public function __construct(MinutesSummary $summary, public readonly string $userId)
    {
        $this->meetingId = $summary->meeting_id;
        $this->status = $summary->status->value;
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel("user.{$this->userId}")];
    }

    /**
     * @return array{meeting_id: string, status: string}
     */
    public function broadcastWith(): array
    {
        return ['meeting_id' => $this->meetingId, 'status' => $this->status];
    }
}
