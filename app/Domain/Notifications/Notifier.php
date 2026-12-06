<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Messages\GroupMessage;
use App\Domain\Realtime\LiveEvent;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

/**
 * Sends group messages (SPEC §11) and live updates (SPEC §15). Everything that tells people about something goes
 * through here, so seeding the demo's history can run with messages off ([muted]).
 */
final class Notifier
{
    private static int $muted = 0;

    /**
     * Runs $work with no messages sent, for seeding and imports.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function muted(callable $work): mixed
    {
        self::$muted++;

        try {
            return $work();
        } finally {
            self::$muted--;
        }
    }

    /**
     * @param  iterable<User>|User  $users
     */
    public function send(iterable|User $users, GroupMessage $message): void
    {
        if (self::$muted === 0) {
            Notification::send($users, $message);
        }
    }

    /**
     * Tells open pages and apps that something changed, once the change is committed (LiveEvent).
     */
    public function live(LiveEvent $event): void
    {
        if (self::$muted === 0) {
            event($event);
        }
    }
}
