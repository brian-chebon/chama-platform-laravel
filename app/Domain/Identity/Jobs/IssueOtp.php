<?php

declare(strict_types=1);

namespace App\Domain\Identity\Jobs;

use App\Domain\Identity\Otp\OtpBroker;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Shared\QueueName;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;

/**
 * Looks the number up, creates a code and texts it, off the request (SPEC §11). Queued for every well-formed number,
 * known or not, so the sign-in endpoint takes the same time either way. A retry sends a fresh code, which replaces the
 * old one. Encrypted because the payload is a phone number.
 */
#[Queue(QueueName::Notifications)]
#[Tries(3)]
final class IssueOtp implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $phone) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(OtpBroker $otp): void
    {
        $otp->issue(PhoneNumber::parse($this->phone));
    }
}
