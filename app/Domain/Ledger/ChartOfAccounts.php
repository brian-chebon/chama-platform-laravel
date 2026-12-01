<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Models\Account;

final readonly class ChartOfAccounts
{
    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * Creates the default chart (SPEC §4) for a new group. Safe to run twice.
     */
    public function createDefaultFor(Group $group): void
    {
        $this->currentGroup->run($group, function (): void {
            foreach (AccountCode::cases() as $code) {
                Account::query()->firstOrCreate(['code' => $code->value], [
                    'name' => $code->label(),
                    'type' => $code->type(),
                    'has_member_subledger' => $code->hasMemberSubledger(),
                ]);
            }
        });
    }
}
