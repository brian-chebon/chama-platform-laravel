<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * The channels a person can turn on or off per kind of message. The in-app inbox (Laravel's database channel) is
 * always on, so nothing is ever lost.
 */
enum Channel: string
{
    case Push = 'push';
    case Sms = 'sms';
    case Mail = 'mail';
}
