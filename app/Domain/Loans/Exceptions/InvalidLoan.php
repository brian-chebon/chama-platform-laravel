<?php

declare(strict_types=1);

namespace App\Domain\Loans\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use App\Domain\Shared\Money;
use DomainException;

/**
 * A loan, product, pledge or repayment that breaks a rule of SPEC §7. Messages are shown to the person as they are.
 */
final class InvalidLoan extends DomainException implements DomainRuleViolation
{
    public static function product(string $why): self
    {
        return new self($why);
    }

    public static function productInactive(): self
    {
        return new self('This loan product is no longer offered.');
    }

    public static function notPositive(): self
    {
        return new self('A loan must be for more than zero.');
    }

    public static function feeTooHigh(): self
    {
        return new self('The processing fee would take the whole loan.');
    }

    /**
     * @param  list<string>  $reasons
     */
    public static function notEligible(array $reasons): self
    {
        return new self('This loan can\'t go ahead: '.implode(' ', $reasons));
    }

    public static function wrongStatus(string $doing, string $status): self
    {
        return new self("A loan can't be {$doing} while it is {$status}.");
    }

    public static function ownGuarantee(): self
    {
        return new self('A borrower can\'t guarantee their own loan.');
    }

    public static function guarantorTwice(): self
    {
        return new self('Each guarantor can be named once.');
    }

    public static function guarantorInactive(string $memberNo): self
    {
        return new self("Member {$memberNo} isn't an active member, so they can't guarantee a loan.");
    }

    public static function notAGuarantor(): self
    {
        return new self('You aren\'t a guarantor on this loan.');
    }

    public static function alreadyAnswered(): self
    {
        return new self('You have already answered this request.');
    }

    public static function guaranteeTooBig(Money $free): self
    {
        return new self("That is more than your free savings of {$free->format()}.");
    }

    public static function borrowerDecides(): self
    {
        return new self('The borrower can\'t take part in deciding their own loan.');
    }

    public static function notOfficial(): self
    {
        return new self('Only an official can do that.');
    }

    public static function notLateEnough(int $after, int $late): self
    {
        return new self("A loan can be marked defaulted when a payment is {$after} days late; this one is {$late}.");
    }

    public static function futureDate(): self
    {
        return new self('That date is in the future.');
    }

    public static function overpaid(Money $owed): self
    {
        return new self("That is more than the {$owed->format()} still owed on this loan.");
    }

    public static function suspenseNeedsMpesa(): self
    {
        return new self('Only an M-Pesa receipt can come from unmatched receipts.');
    }
}
