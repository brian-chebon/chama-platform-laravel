<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

final class InvalidContribution extends DomainException implements DomainRuleViolation
{
    public static function notPositive(): self
    {
        return new self('A contribution must be more than zero.');
    }

    public static function inactiveMember(string $memberNo): self
    {
        return new self("Member {$memberNo} is not active.");
    }

    public static function inactiveSchedule(string $name): self
    {
        return new self("The schedule \"{$name}\" is not active.");
    }

    public static function futureDate(): self
    {
        return new self('A contribution cannot be received in the future.');
    }

    public static function alreadyVoided(): self
    {
        return new self('This contribution is already voided.');
    }

    public static function unsupportedAccount(string $code): self
    {
        return new self("Contributions can go to member savings (2000), the merry-go-round pot (2100) or the welfare fund (2200), not {$code}.");
    }

    public static function dueDay(string $reason): self
    {
        return new self("Invalid due day: {$reason}");
    }

    public static function idempotencyConflict(string $key): self
    {
        return new self("Key \"{$key}\" was already used for a different contribution.");
    }
}
