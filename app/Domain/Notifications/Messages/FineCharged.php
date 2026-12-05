<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Messages;

use App\Domain\Notifications\NotificationType;
use App\Domain\Shared\QueueName;
use Illuminate\Queue\Attributes\Queue;

/**
 * A fine was charged to the member, by hand or under a rule.
 */
#[Queue(QueueName::Notifications)]
final class FineCharged extends GroupMessage
{
    public function __construct(string $groupId, string $groupName, public readonly string $amount, public readonly string $reason)
    {
        parent::__construct($groupId, $groupName);
    }

    public function type(): NotificationType
    {
        return NotificationType::FineCharged;
    }

    public function title(): string
    {
        return __('Fine of :amount', ['amount' => $this->amount]);
    }

    public function body(): string
    {
        return $this->reason;
    }

    public function path(): string
    {
        return '/fines';
    }
}
