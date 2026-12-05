<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Policies;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\MeetingPermissions;
use App\Models\User;

/**
 * Every member sees the group's meetings and the published minutes; officials run meetings; the secretary or the
 * chairperson reviews and publishes the minutes (SPEC §1, §9).
 */
final readonly class MeetingPolicy
{
    public function __construct(private CurrentGroup $currentGroup) {}

    public function viewAny(User $user): bool
    {
        return $this->currentGroup->membership()->user_id === $user->getKey();
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user) && MeetingPermissions::canRun($this->currentGroup->membership());
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }

    public function publish(User $user): bool
    {
        return $this->viewAny($user) && MeetingPermissions::canPublish($this->currentGroup->membership());
    }
}
