<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * A meeting step that breaks a rule (SPEC §9). Messages are shown to the person.
 */
final class MeetingRefused extends DomainException implements DomainRuleViolation
{
    public static function notOfficial(): self
    {
        return new self(__('Only an official can do this.'));
    }

    public static function notSecretary(): self
    {
        return new self(__('Only the secretary or the chairperson can review and publish minutes.'));
    }

    public static function titleMissing(): self
    {
        return new self(__('Give the meeting a title.'));
    }

    public static function notScheduled(): self
    {
        return new self(__('This meeting is closed or cancelled.'));
    }

    public static function notYet(): self
    {
        return new self(__('A meeting can only be closed once it has started.'));
    }

    public static function notAMember(string $memberNo): self
    {
        return new self(__('Member :member was not in the group for this meeting.', ['member' => $memberNo]));
    }

    public static function arrivalWithoutAttending(): self
    {
        return new self(__('Only a member who came can have an arrival time.'));
    }

    public static function minutesEmpty(): self
    {
        return new self(__('The minutes are empty.'));
    }

    public static function minutesPublished(): self
    {
        return new self(__('These minutes are published and can no longer change.'));
    }

    public static function minutesNotReady(string $needed): self
    {
        return new self(__('The minutes must be :status first.', ['status' => __($needed)]));
    }

    public static function cancelled(): self
    {
        return new self(__('This meeting was cancelled.'));
    }
}
