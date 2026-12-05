<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use Illuminate\Support\Facades\Log;

/**
 * Writes pushes to the log instead of sending them, for development (PUSH_DRIVER=log). Tokens are cut short.
 */
final class LogPushSender implements PushSender
{
    public function send(string $token, string $title, string $body, array $data = []): bool
    {
        Log::info('Push to '.substr($token, 0, 8).'…', ['title' => $title, 'body' => $body, 'data' => $data]);

        return true;
    }
}
