<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Models;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use App\Domain\Sync\Syncs;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One payment towards a schedule. The money is in the ledger (journal_entry_id); this row records whose payment it was
 * and for what, so arrears can be worked out as expected minus paid (SPEC §6).
 *
 * A mistake is voided, never edited: voiding reverses the journal entry and keeps the row.
 *
 * @property string $id
 * @property string $group_id
 * @property string $schedule_id
 * @property string $member_id
 * @property Money $amount_minor
 * @property PaymentMethod $method
 * @property Carbon $received_on
 * @property string|null $journal_entry_id
 * @property string|null $recorded_by
 * @property string|null $idempotency_key
 * @property Carbon|null $voided_at
 * @property string|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ContributionSchedule $schedule
 * @property-read Membership $member
 * @property-read JournalEntry|null $journalEntry
 */
#[Fillable([
    'group_id', 'schedule_id', 'member_id', 'amount_minor', 'method', 'received_on', 'journal_entry_id', 'recorded_by',
    'idempotency_key', 'voided_at', 'voided_by', 'void_reason',
])]
class Contribution extends Model
{
    use BelongsToGroup, HasUlids, Syncs;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => MoneyCast::class,
            'method' => PaymentMethod::class,
            'received_on' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ContributionSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ContributionSchedule::class, 'schedule_id');
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function counted(Builder $query): void
    {
        $query->whereNull('voided_at');
    }
}
