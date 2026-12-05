<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Messaging\Sms\SmsSender;
use App\Domain\Notifications\Messages\GroupMessage;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Texts a message to the person's phone (SPEC §11). The notification is already queued, so this sends at once.
 */
final readonly class SmsChannel
{
    public function __construct(private SmsSender $sms) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if ($notifiable instanceof User && $notifiable->phone !== null && $notification instanceof GroupMessage) {
            $this->sms->send($notifiable->phone, $notification->toSms());
        }
    }
}
