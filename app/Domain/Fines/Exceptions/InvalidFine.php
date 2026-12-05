<?php

declare(strict_types=1);

namespace App\Domain\Fines\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * A fine or fine rule that breaks a rule of SPEC §6. Messages are shown to the person as they are.
 */
final class InvalidFine extends DomainException implements DomainRuleViolation
{
    public static function amountOrRate(): self
    {
        return new self('Give a fine rule either a fixed amount or a percentage, not both.');
    }

    public static function rateNotAllowed(): self
    {
        return new self('Only late-contribution fines can be a percentage of the amount due.');
    }

    public static function scheduleRequired(): self
    {
        return new self('A late-contribution fine needs the contribution schedule it watches.');
    }

    public static function scheduleNotAllowed(): self
    {
        return new self('Only late-contribution fines watch a contribution schedule.');
    }

    public static function graceDays(int $max): self
    {
        return new self("Grace days must be between 0 and {$max}.");
    }

    public static function notPositive(): self
    {
        return new self('A fine must be more than zero.');
    }

    public static function inactiveMember(string $memberNo): self
    {
        return new self("Member {$memberNo} is not active, so they can't be fined.");
    }

    public static function futureDate(): self
    {
        return new self('A fine can\'t be charged for a date in the future.');
    }

    public static function reasonMissing(): self
    {
        return new self('Say what the fine is for.');
    }

    public static function notOutstanding(): self
    {
        return new self('Only a fine that is still owed can be waived.');
    }

    public static function partlyPaid(): self
    {
        return new self(__('Part of this fine is paid, so it can no longer be waived.'));
    }

    public static function notOwed(): self
    {
        return new self(__('This fine is not owed any more.'));
    }

    public static function overpaid(string $remaining): self
    {
        return new self(__('Only :amount is still owed on this fine.', ['amount' => $remaining]));
    }

    public static function notTreasurer(): self
    {
        return new self(__('Only the treasurer records payments.'));
    }
}
