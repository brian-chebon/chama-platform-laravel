<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Jobs;

use App\Domain\Messaging\Sms\SmsSender;
use App\Domain\Shared\QueueName;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;

/**
 * Sends one text from the queue (SPEC §11: every send is queued). Encrypted, because the payload can hold a sign-in
 * code and the queue is a database table or Redis.
 */
#[Queue(QueueName::Notifications)]
#[Tries(3)]
final class SendSms implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $to,
        public readonly string $message,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(SmsSender $sender): void
    {
        $sender->send($this->to, $this->message);
    }
}
