<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Events;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Realtime\LiveEvent;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * Money was counted for a member (SPEC §15): cash from the treasurer, an M-Pesa prompt, a paybill receipt. Live mode
 * at a meeting shows the day's total rising as the treasurer records cash (SPEC §9). Only ids and the date go out on
 * the group channel; who paid what is on the pages that check who may see it.
 */
final class ContributionRecorded extends LiveEvent
{
    public readonly string $contributionId;

    public readonly string $groupId;

    public readonly string $scheduleId;

    public readonly string $receivedOn;

    public function __construct(Contribution $contribution)
    {
        $this->contributionId = $contribution->id;
        $this->groupId = $contribution->group_id;
        $this->scheduleId = $contribution->schedule_id;
        $this->receivedOn = $contribution->received_on->toDateString();
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("group.{$this->groupId}")];
    }

    /**
     * @return array{contribution_id: string, schedule_id: string, received_on: string}
     */
    public function broadcastWith(): array
    {
        return [
            'contribution_id' => $this->contributionId,
            'schedule_id' => $this->scheduleId,
            'received_on' => $this->receivedOn,
        ];
    }
}
