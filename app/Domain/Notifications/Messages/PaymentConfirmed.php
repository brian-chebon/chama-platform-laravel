<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Messages;

use App\Domain\Notifications\NotificationType;
use App\Domain\Shared\QueueName;
use Illuminate\Queue\Attributes\Queue;

/**
 * An M-Pesa payment was received and counted as the member's contribution.
 */
#[Queue(QueueName::Notifications)]
final class PaymentConfirmed extends GroupMessage
{
    public function __construct(string $groupId, string $groupName, public readonly string $amount, public readonly string $schedule, public readonly ?string $receipt)
    {
        parent::__construct($groupId, $groupName);
    }

    public function type(): NotificationType
    {
        return NotificationType::PaymentConfirmed;
    }

    public function title(): string
    {
        return __('Payment received');
    }

    public function body(): string
    {
        return $this->receipt === null
            ? __(':amount for :schedule is counted.', ['amount' => $this->amount, 'schedule' => $this->schedule])
            : __(':amount for :schedule is counted. M-Pesa receipt :receipt.', ['amount' => $this->amount, 'schedule' => $this->schedule, 'receipt' => $this->receipt]);
    }

    public function path(): string
    {
        return '/';
    }
}
