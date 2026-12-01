<?php

declare(strict_types=1);

namespace App\Domain\Groups\Tenancy;

use App\Domain\Groups\Exceptions\MissingCurrentGroup;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use LogicException;

/**
 * The group (tenant) the current request, job or command is acting for.
 *
 * Registered as a scoped binding, so it is reset between requests and queued jobs. It is set by the ResolveCurrentGroup
 * middleware for web and API routes, and by run() in jobs, commands and tests.
 */
final class CurrentGroup
{
    private ?Group $group = null;

    private ?Membership $membership = null;

    public function set(Group $group, ?Membership $membership = null): void
    {
        $this->group = $group;
        $this->membership = $membership;
    }

    public function forget(): void
    {
        $this->group = null;
        $this->membership = null;
    }

    /**
     * The membership of the person acting in this group: set for web and API requests, absent in jobs and commands.
     */
    public function membership(): Membership
    {
        return $this->membership ?? throw new LogicException('No acting membership: this is not a member request.');
    }

    public function has(): bool
    {
        return $this->group instanceof Group;
    }

    /**
     * True on a member request: a group route where the middleware found the person's active membership.
     */
    public function hasMembership(): bool
    {
        return $this->membership instanceof Membership;
    }

    public function get(): Group
    {
        return $this->group ?? throw new MissingCurrentGroup('No current group is set.');
    }

    public function id(): ?string
    {
        return $this->group?->getKey();
    }

    /**
     * Runs $callback with $group as the current group, then restores whatever was current before.
     *
     * @template T
     *
     * @param  callable(Group): T  $callback
     * @return T
     */
    public function run(Group $group, callable $callback): mixed
    {
        $previous = $this->group;
        $this->group = $group;

        try {
            return $callback($group);
        } finally {
            $this->group = $previous;
        }
    }
}
