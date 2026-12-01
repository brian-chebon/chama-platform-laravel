<?php

declare(strict_types=1);

namespace App\Domain\Groups\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * An invite that the group's rules don't allow. Messages are shown to the official as they are.
 */
final class InvalidInvite extends DomainException implements DomainRuleViolation
{
    public static function alreadyMember(string $memberNo): self
    {
        return new self("This person is already in the group as member {$memberNo}.");
    }

    public static function suspended(string $memberNo): self
    {
        return new self("Member {$memberNo} is suspended. Lift the suspension instead of inviting them again.");
    }

    public static function emailTaken(): self
    {
        return new self('That email address belongs to another account. Leave it out, or use the phone number that account has.');
    }
}
