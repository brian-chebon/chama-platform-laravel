<?php

declare(strict_types=1);

namespace App\Domain\Ai\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * An AI request the platform won't send (SPEC §20). Messages are shown to the person.
 */
final class AiRefused extends DomainException implements DomainRuleViolation
{
    public static function notEnabled(): self
    {
        return new self(__('AI is not turned on for this group.'));
    }

    public static function capReached(): self
    {
        return new self(__("This group has used this month's AI allowance. It renews on the 1st."));
    }

    public static function noMinutes(): self
    {
        return new self(__('Write the meeting notes first: the summary is made from them.'));
    }

    public static function noRecords(): self
    {
        return new self(__('There is nothing to answer from yet: upload the constitution, or publish some minutes.'));
    }

    public static function minutesPublished(): self
    {
        return new self(__('These minutes are published and can no longer change.'));
    }
}
