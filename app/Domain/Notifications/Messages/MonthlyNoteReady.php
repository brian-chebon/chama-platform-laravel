<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Messages;

use App\Domain\Ai\Models\MemberNote;
use App\Domain\Notifications\NotificationType;
use App\Domain\Shared\QueueName;
use Illuminate\Queue\Attributes\Queue;

/**
 * A member's note on last month is ready (ai:collect-batches, SPEC §20c).
 */
#[Queue(QueueName::Notifications)]
final class MonthlyNoteReady extends GroupMessage
{
    /**
     * @param  string  $month  YYYY-MM
     */
    public function __construct(string $groupId, string $groupName, public readonly string $month)
    {
        parent::__construct($groupId, $groupName);
    }

    public function type(): NotificationType
    {
        return NotificationType::MonthlyNote;
    }

    public function title(): string
    {
        return __('Your note on :month', ['month' => $this->monthName()]);
    }

    public function body(): string
    {
        return __('Your savings, loans and contributions last month, in a few plain words.');
    }

    public function path(): string
    {
        return '/';
    }

    /** In the language of the message, e.g. "November 2026" or "Novemba 2026". */
    private function monthName(): string
    {
        return MemberNote::monthName($this->month, app()->getLocale());
    }
}
