<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Messages;

use App\Domain\Notifications\NotificationType;
use App\Domain\Shared\QueueName;
use Illuminate\Queue\Attributes\Queue;

/**
 * A meeting was put in the calendar.
 */
#[Queue(QueueName::Notifications)]
final class MeetingScheduled extends GroupMessage
{
    /**
     * @param  string  $when  in the group's timezone, "2026-04-25 14:00"
     */
    public function __construct(string $groupId, string $groupName, public readonly string $meeting, public readonly string $when, public readonly ?string $location)
    {
        parent::__construct($groupId, $groupName);
    }

    public function type(): NotificationType
    {
        return NotificationType::MeetingScheduled;
    }

    public function title(): string
    {
        return __('Meeting: :title', ['title' => $this->meeting]);
    }

    public function body(): string
    {
        return $this->location === null
            ? __('On :when.', ['when' => $this->when])
            : __('On :when at :place.', ['when' => $this->when, 'place' => $this->location]);
    }

    public function path(): string
    {
        return '/meetings';
    }
}
