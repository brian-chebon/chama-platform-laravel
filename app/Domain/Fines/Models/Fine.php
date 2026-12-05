<?php

declare(strict_types=1);

namespace App\Domain\Fines\Models;

use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Models\ContributionPeriod;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * A fine charged to a member (SPEC §6). The money is in the ledger: debit fines receivable (the member's), credit fines
 * income. A waiver reverses that entry after two officials agree; the row stays, marked waived.
 *
 * @property string $id
 * @property string $group_id
 * @property string $member_id
 * @property string|null $rule_id
 * @property string|null $period_id
 * @property string|null $meeting_id
 * @property string $reason
 * @property Money $amount_minor
 * @property Money $paid_minor
 * @property FineStatus $status
 * @property Carbon $charged_on
 * @property string|null $journal_entry_id
 * @property string|null $charged_by
 * @property string|null $waiver_entry_id
 * @property Carbon|null $waived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Membership $member
 * @property-read FineRule|null $rule
 * @property-read ContributionPeriod|null $period
 * @property-read JournalEntry|null $journalEntry
 */
#[Fillable([
    'group_id', 'member_id', 'rule_id', 'period_id', 'meeting_id', 'reason', 'amount_minor', 'paid_minor', 'status', 'charged_on', 'journal_entry_id',
    'charged_by', 'waiver_entry_id', 'waived_at',
])]
class Fine extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => MoneyCast::class,
            'paid_minor' => MoneyCast::class,
            'status' => FineStatus::class,
            'charged_on' => 'date',
            'waived_at' => 'datetime',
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
     * @return BelongsTo<FineRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(FineRule::class, 'rule_id');
    }

    /**
     * @return BelongsTo<ContributionPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(ContributionPeriod::class, 'period_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return MorphMany<Approval, $this>
     */
    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'subject');
    }

    public function isOutstanding(): bool
    {
        return $this->status === FineStatus::Outstanding;
    }

    /** What is still owed. */
    public function remaining(): Money
    {
        return $this->amount_minor->minus($this->paid_minor);
    }

    /**
     * @return HasMany<FinePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(FinePayment::class);
    }
}
