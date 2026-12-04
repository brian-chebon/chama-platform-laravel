<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * A merry-go-round step that breaks a rule of SPEC §8. Messages are shown to the person as they are.
 */
final class InvalidMerryGoRound extends DomainException implements DomainRuleViolation
{
    public static function because(string $why): self
    {
        return new self($why);
    }
}
