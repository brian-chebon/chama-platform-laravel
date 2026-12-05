<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\Messages\GroupMessage;
use App\Domain\Notifications\Push\PushSender;
use App\Models\Device;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Pushes a message to every phone the person is signed in on (SPEC §11). A token Firebase no longer knows (the app
 * was removed) is forgotten, so it isn't tried again.
 */
final readonly class PushChannel
{
    public function __construct(private PushSender $push) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! $notification instanceof GroupMessage) {
            return;
        }

        foreach ($notifiable->devices()->whereNotNull('fcm_token')->get() as $device) {
            /** @var Device $device */
            if (! $this->push->send((string) $device->fcm_token, $notification->title(), $notification->body(), $notification->link())) {
                $device->forceFill(['fcm_token' => null])->save();
            }
        }
    }
}
