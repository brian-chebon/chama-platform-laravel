<?php

declare(strict_types=1);

namespace App\Domain\Groups\Actions;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;

/**
 * Issues member numbers ("0001", "0002", ...), unique per group. M-Pesa C2B payments quote the member number as the
 * account reference, so numbers are never reused.
 */
final readonly class MemberNumbers
{
    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * Call inside a transaction. The group row is locked so two invites can't take the same number.
     */
    public function next(Group $group): string
    {
        Group::query()->whereKey($group->getKey())->lockForUpdate()->first();

        $highest = $this->currentGroup->run($group, fn () => Membership::query()
            ->pluck('member_no')
            ->map(fn (string $number): int => (int) $number)
            ->max()) ?? 0;

        return str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT);
    }
}
