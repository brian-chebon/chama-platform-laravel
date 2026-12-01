<?php

namespace Tests\Concerns;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\ChartOfAccounts;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Shared\Money;

trait InteractsWithGroups
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createGroupWithChart(array $attributes = []): Group
    {
        $group = Group::factory()->create($attributes);
        resolve(ChartOfAccounts::class)->createDefaultFor($group);

        return $group;
    }

    protected function actingInGroup(Group $group): Group
    {
        resolve(CurrentGroup::class)->set($group);

        return $group;
    }

    protected function createMember(MembershipRole $role = MembershipRole::Member): Membership
    {
        return Membership::factory()->role($role)->create();
    }

    protected function cashContribution(Membership $member, int $minor, ?string $idempotencyKey = null): EntryData
    {
        return new EntryData(
            type: EntryType::Contribution,
            description: 'Cash contribution at meeting',
            lines: [
                LineData::debit(AccountCode::CashWithTreasurer, Money::ofMinor($minor)),
                LineData::credit(AccountCode::MemberSavings, Money::ofMinor($minor), $member),
            ],
            idempotencyKey: $idempotencyKey,
        );
    }
}
