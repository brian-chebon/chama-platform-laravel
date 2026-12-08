<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * The kinds of message the platform sends (SPEC §11), each with the channels it uses unless the person turns them
 * off. The in-app inbox always gets every message.
 */
enum NotificationType: string
{
    /** An M-Pesa payment was received and counted. */
    case PaymentConfirmed = 'payment_confirmed';

    /** A contribution is due in two days. */
    case ContributionReminder = 'contribution_reminder';

    /** Another official asked for something only a second official can approve. */
    case ApprovalNeeded = 'approval_needed';

    case FineCharged = 'fine_charged';

    case MeetingScheduled = 'meeting_scheduled';

    /** A loan they guarantee is being written off with the guarantors paying, or their savings were taken for it. */
    case GuaranteeCalled = 'guarantee_called';

    /** The member's note on last month is ready (SPEC §20c). */
    case MonthlyNote = 'monthly_note';

    /** A statement the official asked to export is ready (SPEC §19). The inbox only: it is for the web page. */
    case ExportReady = 'export_ready';

    /**
     * @return list<Channel>
     */
    public function defaultChannels(): array
    {
        return match ($this) {
            self::PaymentConfirmed, self::ContributionReminder, self::MeetingScheduled, self::GuaranteeCalled => [Channel::Push, Channel::Sms],
            self::ApprovalNeeded => [Channel::Push, Channel::Mail],
            self::FineCharged, self::MonthlyNote => [Channel::Push],
            self::ExportReady => [],
        };
    }
}
