<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Domain\Shared\QueueName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

/**
 * Asks the owner of an address to confirm it before it becomes someone's login email (SPEC §12). Sent to the new
 * address, not to the person, in the person's language. Queued and encrypted: the link is as good as a password reset
 * for someone who has no password yet.
 */
#[Queue(QueueName::Notifications)]
final class ConfirmEmailAddress extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        public readonly string $url,
        public readonly int $minutes,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = (string) config('app.name');

        return (new MailMessage)
            ->subject(__('Confirm your email address for :app', ['app' => $app]))
            ->greeting(__('Hello :name,', ['name' => $this->name]))
            ->line(__('You asked to use this email address with your :app account. Confirm it to sign in to the web app with it and to get emails from your groups.', ['app' => $app]))
            ->action(__('Confirm email address'), $this->url)
            ->line(__('The link works for :minutes minutes.', ['minutes' => $this->minutes]))
            ->line(__('If you didn\'t ask for this, ignore this email. Nothing changes until the link is opened.'))
            ->salutation($app);
    }
}
