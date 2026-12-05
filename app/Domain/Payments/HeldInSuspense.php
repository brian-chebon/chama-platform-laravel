<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * Real money that reached the group but sits in 2900 (unallocated receipts) until two officials say whose it is
 * (SPEC §4, §10): a paybill or till payment nobody could match, or a paid prompt for a member who left meanwhile.
 */
interface HeldInSuspense
{
    public function isUnallocated(): bool;

    public function heldAmount(): Money;

    /** When the money arrived, for the contribution's date. */
    public function receivedAt(): CarbonImmutable;

    /** The issue that lists this payment on the reconciliation page. */
    public function suspenseIssue(): ReconciliationIssueType;

    /** The allocation's ledger idempotency key, so one payment is never allocated twice. */
    public function allocationKey(): string;

    public function markAllocated(Membership $member, ContributionSchedule $schedule, Contribution $contribution): void;
}
