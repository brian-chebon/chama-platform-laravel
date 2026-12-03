<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * An email change that can't go ahead. Messages are shown to the person as they are (translated on the web).
 */
final class EmailChangeRefused extends DomainException implements DomainRuleViolation
{
    public static function alreadyYours(): self
    {
        return new self('This is already your email address.');
    }

    public static function linkOutdated(): self
    {
        return new self('This link is for an email address you have since changed. Use the newest link, or ask for a new one in the app.');
    }

    public static function taken(): self
    {
        return new self('This email address already belongs to another account.');
    }
}
