<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use RuntimeException;
use Throwable;

/**
 * Safaricom couldn't be reached, timed out or failed. The API answers 503; queued work retries.
 */
final class GatewayUnavailable extends RuntimeException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self("M-Pesa is unavailable: {$reason}", previous: $previous);
    }
}
