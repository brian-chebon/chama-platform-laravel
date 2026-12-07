<?php

declare(strict_types=1);

namespace App\Domain\Payments\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

final class PaymentRefused extends DomainException implements DomainRuleViolation
{
    public static function urlRefusedByDaraja(string $word): self
    {
        return new self("Safaricom refuses callback URLs containing \"{$word}\". Change MPESA_CALLBACK_BASE_URL or generate a new MPESA_CALLBACK_SECRET.");
    }

    public static function urlNotHttps(): self
    {
        return new self('Safaricom needs HTTPS callback URLs in production.');
    }

    public static function notSetUp(): self
    {
        return new self('This group hasn\'t set up M-Pesa payments yet.');
    }

    public static function wholeShillings(): self
    {
        return new self('M-Pesa takes whole shillings only.');
    }

    public static function outOfRange(int $max): self
    {
        return new self('M-Pesa takes between KES 1 and KES '.number_format($max).' in one payment.');
    }

    public static function notKenyan(): self
    {
        return new self('M-Pesa prompts go to Kenyan mobile numbers only.');
    }

    public static function inactiveMember(string $memberNo): self
    {
        return new self("Member {$memberNo} is not active.");
    }

    public static function inactiveSchedule(string $name): self
    {
        return new self("The schedule \"{$name}\" is not active.");
    }

    public static function notYours(): self
    {
        return new self('You can pay your own fines and loans by M-Pesa. The treasurer records other payments.');
    }

    public static function nothingOwed(): self
    {
        return new self('Nothing is owed on this any more.');
    }

    public static function moreThanOwed(string $owed): self
    {
        return new self("That is more than is owed ({$owed}).");
    }

    public static function alreadyPrompting(): self
    {
        return new self('A payment prompt is already on its way to your phone. Finish or cancel it first, then try again.');
    }
}
