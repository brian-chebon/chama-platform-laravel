<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Messages;

use App\Domain\Notifications\NotificationType;
use App\Domain\Shared\QueueName;
use Illuminate\Queue\Attributes\Queue;

/**
 * A contribution falls due in two days (notifications:reminders).
 */
#[Queue(QueueName::Notifications)]
final class ContributionReminder extends GroupMessage
{
    public function __construct(
        string $groupId,
        string $groupName,
        public readonly string $schedule,
        public readonly string $amount,
        public readonly string $dueOn,
        public readonly ?string $arrears,
    ) {
        parent::__construct($groupId, $groupName);
    }

    public function type(): NotificationType
    {
        return NotificationType::ContributionReminder;
    }

    public function title(): string
    {
        return __(':schedule is due on :date', ['schedule' => $this->schedule, 'date' => $this->dueOn]);
    }

    public function body(): string
    {
        return $this->arrears === null
            ? __('Pay :amount by M-Pesa in the app, or in cash to the treasurer.', ['amount' => $this->amount])
            : __('Pay :amount, and :arrears you are behind by, by M-Pesa in the app or in cash to the treasurer.', ['amount' => $this->amount, 'arrears' => $this->arrears]);
    }

    public function path(): string
    {
        return '/pay';
    }
}
