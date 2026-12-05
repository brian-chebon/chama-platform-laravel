<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

/**
 * Sends one push message to one phone app (SPEC §11). Chosen by PUSH_DRIVER: `fcm` (Firebase Cloud Messaging, HTTP
 * v1), `log` for development, `array` for tests.
 */
interface PushSender
{
    /**
     * @param  array<string, string>  $data  for the app's deep link (SPEC §3.10)
     * @return bool false when the token is no longer valid (the app was removed), so it can be forgotten
     */
    public function send(string $token, string $title, string $body, array $data = []): bool;
}
