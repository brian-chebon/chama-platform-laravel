<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Sms;

/**
 * Keeps texts in memory, for tests and the demo. Like the `array` mail driver, nothing leaves the process.
 */
final class ArraySmsSender implements SmsSender
{
    /** @var list<array{to: string, message: string}> */
    public array $sent = [];

    public function send(string $to, string $message): void
    {
        $this->sent[] = ['to' => $to, 'message' => $message];
    }

    /**
     * @return list<string>
     */
    public function messagesTo(string $to): array
    {
        return array_values(array_map(
            fn (array $sms): string => $sms['message'],
            array_filter($this->sent, fn (array $sms): bool => $sms['to'] === $to),
        ));
    }
}
