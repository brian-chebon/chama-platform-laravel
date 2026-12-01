<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * A posting that would break the ledger's rules. Nothing is written when this is thrown.
 */
final class InvalidPosting extends DomainException implements DomainRuleViolation
{
    public static function tooFewLines(): self
    {
        return new self('An entry needs at least two lines.');
    }

    public static function lineSides(int $index): self
    {
        return new self("Line {$index} must have exactly one positive side: a debit or a credit, not both or neither.");
    }

    public static function unbalanced(int $debits, int $credits): self
    {
        return new self("Debits ({$debits}) and credits ({$credits}) must be equal.");
    }

    public static function unknownAccount(string $code): self
    {
        return new self("The current group has no account {$code}.");
    }

    public static function memberRequired(string $code): self
    {
        return new self("Account {$code} keeps a member sub-ledger, so the line must name a member.");
    }

    public static function memberNotAllowed(string $code): self
    {
        return new self("Account {$code} has no member sub-ledger, so the line must not name a member.");
    }

    public static function unknownMember(string $memberId): self
    {
        return new self("Member {$memberId} is not in the current group.");
    }

    public static function alreadyReversed(string $entryId): self
    {
        return new self("Entry {$entryId} has already been reversed.");
    }

    public static function idempotencyConflict(string $key): self
    {
        return new self("Idempotency key \"{$key}\" was already used for a different posting.");
    }

    public static function cannotReverseReversal(string $entryId): self
    {
        return new self("Entry {$entryId} is itself a reversal. Post a new entry instead.");
    }
}
