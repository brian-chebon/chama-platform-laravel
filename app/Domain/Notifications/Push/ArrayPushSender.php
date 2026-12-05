<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

/**
 * Keeps pushes in memory, for tests (PUSH_DRIVER=array). Tokens in $gone answer as unregistered.
 */
final class ArrayPushSender implements PushSender
{
    /** @var list<array{token: string, title: string, body: string, data: array<string, string>}> */
    public array $sent = [];

    /** @var list<string> */
    public array $gone = [];

    public function send(string $token, string $title, string $body, array $data = []): bool
    {
        if (in_array($token, $this->gone, true)) {
            return false;
        }

        $this->sent[] = ['token' => $token, 'title' => $title, 'body' => $body, 'data' => $data];

        return true;
    }
}
