<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use App\Domain\Shared\DomainRuleViolation;
use RuntimeException;

/**
 * Safaricom answered and said no. Its message is shown to the person (422 `domain_rule`), so it never holds secrets.
 */
final class GatewayRefused extends RuntimeException implements DomainRuleViolation
{
    public static function because(string $reason): self
    {
        return new self("M-Pesa didn't accept the request: {$reason}");
    }
}
