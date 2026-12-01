<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Sms;

/**
 * Sends one text message (SPEC §11). The driver is chosen by SMS_DRIVER: `africastalking` in production, `log` in
 * development and `array` in tests.
 */
interface SmsSender
{
    /**
     * @param  string  $to  an E.164 number
     *
     * @throws SmsFailed when the gateway refuses the message
     */
    public function send(string $to, string $message): void;
}
