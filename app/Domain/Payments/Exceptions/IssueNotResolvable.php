<?php

declare(strict_types=1);

namespace App\Domain\Payments\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * A reconciliation issue that can't be closed the way asked (SPEC §10, ADR 0011).
 */
final class IssueNotResolvable extends DomainException implements DomainRuleViolation
{
    public static function notOpen(): self
    {
        return new self(__('This issue is already resolved.'));
    }

    public static function byAllocation(): self
    {
        return new self(__('Money in 2900 is closed by allocating it to a member.'));
    }

    public static function outcome(): self
    {
        return new self(__('That is not a way to close this kind of issue.'));
    }

    public static function receiptFormat(): self
    {
        return new self(__('An M-Pesa receipt is 10 letters and digits, such as SLK4H7RT2B.'));
    }

    public static function receiptUsed(string $receipt): self
    {
        return new self(__('The receipt :receipt is already on another payment.', ['receipt' => $receipt]));
    }

    public static function paidOn(): self
    {
        return new self(__('The payment date must be between the day of the prompt and today.'));
    }

    public static function neverSent(): self
    {
        return new self(__('This prompt never reached Safaricom, so it can only be closed as not paid.'));
    }

    public static function settledMeanwhile(): self
    {
        return new self(__('M-Pesa has settled this payment since the request; nothing is left to decide.'));
    }
}
