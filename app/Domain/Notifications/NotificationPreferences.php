<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Channels\PushChannel;
use App\Domain\Notifications\Channels\SmsChannel;
use App\Models\User;

/**
 * Which channels a message goes through for one person (SPEC §11): the inbox always, then each channel the kind of
 * message uses by default, unless the person turned it off, and only where they can be reached (an email address for
 * mail, a phone for texts, a registered phone app for push).
 */
final class NotificationPreferences
{
    /**
     * @return list<string> Laravel channel names
     */
    public function channelsFor(User $user, NotificationType $type): array
    {
        $channels = ['database'];

        foreach ($type->defaultChannels() as $channel) {
            if ($this->wants($user, $type, $channel) && $this->reachable($user, $channel)) {
                $channels[] = match ($channel) {
                    Channel::Push => PushChannel::class,
                    Channel::Sms => SmsChannel::class,
                    Channel::Mail => 'mail',
                };
            }
        }

        return $channels;
    }

    /**
     * Every kind of message with each of its channels and whether it is on, for the settings page and the API.
     *
     * @return array<string, array<string, bool>>
     */
    public function all(User $user): array
    {
        $all = [];

        foreach (NotificationType::cases() as $type) {
            foreach ($type->defaultChannels() as $channel) {
                $all[$type->value][$channel->value] = $this->wants($user, $type, $channel);
            }
        }

        return $all;
    }

    /**
     * Saves the person's choices. Only channels a kind of message uses can be set; anything else is ignored.
     *
     * @param  array<array-key, mixed>  $choices  {type: {channel: bool}}
     */
    public function save(User $user, array $choices): void
    {
        $saved = [];

        foreach (NotificationType::cases() as $type) {
            foreach ($type->defaultChannels() as $channel) {
                $choice = $choices[$type->value][$channel->value] ?? null;
                $on = is_bool($choice) ? $choice : $this->wants($user, $type, $channel);

                if (! $on) {
                    $saved[$type->value][$channel->value] = false;
                }
            }
        }

        $user->forceFill(['notification_preferences' => $saved === [] ? null : $saved])->save();
    }

    private function wants(User $user, NotificationType $type, Channel $channel): bool
    {
        return ($user->notification_preferences[$type->value][$channel->value] ?? true) !== false;
    }

    private function reachable(User $user, Channel $channel): bool
    {
        return match ($channel) {
            Channel::Mail => $user->email !== null && $user->email_verified_at !== null,
            Channel::Sms => $user->phone !== null,
            Channel::Push => $user->devices()->whereNotNull('fcm_token')->exists(),
        };
    }
}
