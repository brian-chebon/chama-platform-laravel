<?php

declare(strict_types=1);

namespace App\Domain\Meetings;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Exceptions\MeetingRefused;

/**
 * Who runs meetings (SPEC §1, §9): any active official schedules them, marks attendance, closes them and drafts the
 * minutes; the secretary or the chairperson reviews and publishes the minutes.
 */
final class MeetingPermissions
{
    public static function canRun(Membership $member): bool
    {
        return $member->isOfficial() && $member->isActive();
    }

    public static function canPublish(Membership $member): bool
    {
        return $member->isActive() && in_array($member->role, [MembershipRole::Secretary, MembershipRole::Chairperson], true);
    }

    /**
     * @throws MeetingRefused
     */
    public static function mustRun(Membership $member): void
    {
        if (! self::canRun($member)) {
            throw MeetingRefused::notOfficial();
        }
    }

    /**
     * @throws MeetingRefused
     */
    public static function mustPublish(Membership $member): void
    {
        if (! self::canPublish($member)) {
            throw MeetingRefused::notSecretary();
        }
    }
}
