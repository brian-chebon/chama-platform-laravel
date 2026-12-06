<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Messages;

use App\Domain\Notifications\NotificationPreferences;
use App\Domain\Notifications\NotificationType;
use App\Domain\Realtime\RealtimeSettings;
use App\Domain\Shared\QueueName;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

/**
 * A message about one group (SPEC §11): the same words in the inbox, a text, a push and an email, written in the
 * person's language when it is sent (User::preferredLocale). Queued, and only after the change that caused it is
 * committed, so nobody hears about something that was rolled back.
 *
 * It carries plain values, not models: a queued model would be loaded outside its group's tenancy.
 */
#[Queue(QueueName::Notifications)]
abstract class GroupMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $groupId, public readonly string $groupName)
    {
        $this->afterCommit();
    }

    abstract public function type(): NotificationType;

    abstract public function title(): string;

    abstract public function body(): string;

    /** Where the app opens it (SPEC §3.10), relative to the group. */
    abstract public function path(): string;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        // Group messages go to people only.
        if (! $notifiable instanceof User) {
            return [];
        }

        $channels = resolve(NotificationPreferences::class)->channelsFor($notifiable, $this->type());

        // The inbox entry also reaches the person's open pages and the app at once (SPEC §15), on `user.{id}`.
        if (resolve(RealtimeSettings::class)->forClients() !== null) {
            $channels[] = 'broadcast';
        }

        return $channels;
    }

    /**
     * The live copy of the inbox entry; Laravel adds the notification's id, so a client can mark it read.
     */
    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable))->onQueue(QueueName::Notifications->value);
    }

    /** Keeps the inbox entry's `type` in the broadcast, which Laravel would set to the class name. */
    public function broadcastType(): string
    {
        return $this->type()->value;
    }

    /**
     * The inbox entry.
     *
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type()->value,
            'group_id' => $this->groupId,
            'group_name' => $this->groupName,
            'title' => $this->title(),
            'body' => $this->body(),
            'path' => $this->path(),
        ];
    }

    /**
     * The push message's data, for the app's deep link.
     *
     * @return array<string, string>
     */
    public function link(): array
    {
        return ['type' => $this->type()->value, 'group_id' => $this->groupId, 'path' => $this->path()];
    }

    public function toSms(): string
    {
        return "{$this->groupName}: {$this->title()}. {$this->body()}";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->groupName}: {$this->title()}")
            ->line($this->body())
            ->action(__('Open :group', ['group' => $this->groupName]), url("/groups/{$this->groupId}"))
            ->salutation((string) config('app.name'));
    }
}
