<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * The queues Horizon works (config/horizon.php). Every queued job and notification names one with the `#[Queue]`
 * attribute, and a test checks that each of these has a supervisor.
 */
enum QueueName: string
{
    /** M-Pesa callbacks and status queries (SPEC §10): Safaricom is answered at once and the work happens here. */
    case Payments = 'payments';

    /** Texts (sign-in codes, invites), emails and push (SPEC §11). */
    case Notifications = 'notifications';

    /** Anything else that can run in the background. */
    case Default = 'default';

    /** Spreadsheet imports and exports (SPEC §19): slow, run on the long connection. */
    case Imports = 'imports';

    /** Claude calls (SPEC §20): slow, run on the long connection. */
    case Ai = 'ai';
}
