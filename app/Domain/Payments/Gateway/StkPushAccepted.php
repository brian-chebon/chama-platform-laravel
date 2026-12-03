<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

/**
 * Safaricom took the request and is prompting the phone. The result comes later, by callback or status query.
 */
final readonly class StkPushAccepted
{
    public function __construct(
        public string $merchantRequestId,
        public string $checkoutRequestId,
        public ?string $customerMessage = null,
    ) {}
}
