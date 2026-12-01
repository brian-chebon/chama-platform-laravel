<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Sms;

use App\Domain\Identity\PhoneNumber;
use Illuminate\Support\Facades\Log;

/**
 * Writes texts to the application log instead of sending them, like the `log` mail driver. For local development
 * only: sign-in codes end up in the log. The container refuses this driver in production.
 */
final readonly class LogSmsSender implements SmsSender
{
    public function send(string $to, string $message): void
    {
        $recipient = PhoneNumber::tryParse($to)?->masked() ?? 'an invalid number';

        Log::info("SMS to {$recipient}: {$message}");
    }
}
