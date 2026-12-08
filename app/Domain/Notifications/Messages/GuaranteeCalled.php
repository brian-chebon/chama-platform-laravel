<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Messages;

use App\Domain\Notifications\NotificationType;
use App\Domain\Shared\QueueName;
use Illuminate\Queue\Attributes\Queue;

/**
 * A guarantor's pledge is being called (SPEC §7): an official asked to write off the loan with the guarantors paying,
 * which a second official still decides, or their savings were taken for it. Money leaving someone's savings is never
 * a surprise.
 */
#[Queue(QueueName::Notifications)]
final class GuaranteeCalled extends GroupMessage
{
    public function __construct(
        string $groupId,
        string $groupName,
        public readonly string $borrower,
        public readonly string $amount,
        public readonly bool $taken,
    ) {
        parent::__construct($groupId, $groupName);
    }

    public function type(): NotificationType
    {
        return NotificationType::GuaranteeCalled;
    }

    public function title(): string
    {
        return $this->taken ? __('Your guarantee was called') : __('Your guarantee may be called');
    }

    public function body(): string
    {
        return $this->taken
            ? __(':amount was taken from your savings to cover the loan to :borrower, which you guaranteed.', ['amount' => $this->amount, 'borrower' => $this->borrower])
            : __('An official asked to write off the loan to :borrower and recover it from the guarantors. If a second official agrees, up to :amount of your savings will be taken.', ['amount' => $this->amount, 'borrower' => $this->borrower]);
    }

    public function path(): string
    {
        return '/loans';
    }
}
