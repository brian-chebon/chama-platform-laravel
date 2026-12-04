<?php

declare(strict_types=1);

namespace App\Domain\Payments\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * An allocation that can't be asked for or carried out (SPEC §10).
 */
final class ReceiptNotAllocatable extends DomainException implements DomainRuleViolation
{
    public static function notUnallocated(): self
    {
        return new self('This payment is not waiting to be allocated.');
    }

    public static function memberCannotContribute(string $memberNo): self
    {
        return new self("Member {$memberNo} is not active, so the payment can't be counted for them.");
    }

    public static function scheduleClosed(string $schedule): self
    {
        return new self("The schedule \"{$schedule}\" is closed.");
    }
}
