<?php

declare(strict_types=1);

namespace App\Domain\Payments\Models;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Payments\Enums\C2bReceiptStatus;
use App\Domain\Payments\Enums\C2bUnmatchedReason;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\HeldInSuspense;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment a member made straight to the group's paybill or till, without a prompt (C2B, SPEC §10).
 *
 * Matched receipts are a contribution at once. The rest sit in 2900 until two officials allocate them (ADR 0010).
 *
 * @property string $id
 * @property string $group_id
 * @property string $trans_id
 * @property string $trans_type
 * @property string $shortcode
 * @property string|null $bill_ref
 * @property Money $amount_minor
 * @property Carbon $paid_at
 * @property string|null $msisdn_masked
 * @property string|null $payer_first_name
 * @property C2bReceiptStatus $status
 * @property C2bUnmatchedReason|null $unmatched_reason
 * @property string|null $member_id
 * @property string|null $schedule_id
 * @property string|null $contribution_id
 * @property string|null $journal_entry_id
 * @property Carbon|null $allocated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Membership|null $member
 * @property-read ContributionSchedule|null $schedule
 * @property-read Contribution|null $contribution
 * @property-read JournalEntry|null $journalEntry
 */
#[Fillable([
    'trans_id', 'trans_type', 'shortcode', 'bill_ref', 'amount_minor', 'paid_at', 'msisdn_masked', 'payer_first_name',
    'status', 'unmatched_reason', 'member_id', 'schedule_id', 'contribution_id', 'journal_entry_id', 'allocated_at',
])]
class MpesaC2bReceipt extends Model implements HeldInSuspense
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => MoneyCast::class,
            'paid_at' => 'datetime',
            'status' => C2bReceiptStatus::class,
            'unmatched_reason' => C2bUnmatchedReason::class,
            'allocated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }

    /**
     * @return BelongsTo<ContributionSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ContributionSchedule::class, 'schedule_id');
    }

    /**
     * @return BelongsTo<Contribution, $this>
     */
    public function contribution(): BelongsTo
    {
        return $this->belongsTo(Contribution::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function isUnallocated(): bool
    {
        return $this->status === C2bReceiptStatus::Unallocated;
    }

    public function heldAmount(): Money
    {
        return $this->amount_minor;
    }

    public function receivedAt(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->paid_at);
    }

    public function suspenseIssue(): ReconciliationIssueType
    {
        return ReconciliationIssueType::UnallocatedReceipt;
    }

    public function allocationKey(): string
    {
        return "c2b-allocation:{$this->getKey()}";
    }

    public function markAllocated(Membership $member, ContributionSchedule $schedule, Contribution $contribution): void
    {
        $this->forceFill([
            'status' => C2bReceiptStatus::Allocated,
            'member_id' => $member->getKey(),
            'schedule_id' => $schedule->getKey(),
            'contribution_id' => $contribution->getKey(),
            'allocated_at' => now(),
        ])->save();
    }
}
