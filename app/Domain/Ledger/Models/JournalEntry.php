<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Ledger\Concerns\Immutable;
use App\Domain\Ledger\Enums\EntryType;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One balanced posting. Created only by LedgerService::post() and never changed afterwards.
 *
 * @property string $id
 * @property string $group_id
 * @property Carbon $posted_at
 * @property Carbon $effective_date
 * @property EntryType $type
 * @property string $description
 * @property string|null $source_type
 * @property string|null $source_id
 * @property string|null $reversal_of_id
 * @property int|null $created_by
 * @property string|null $idempotency_key
 * @property Carbon|null $created_at
 * @property-read Collection<int, JournalLine> $lines
 * @property-read JournalEntry|null $reversalOf
 * @property-read JournalEntry|null $reversedBy
 */
#[Fillable([
    'group_id', 'posted_at', 'effective_date', 'type', 'description', 'source_type', 'source_id', 'reversal_of_id',
    'created_by', 'idempotency_key',
])]
class JournalEntry extends Model
{
    use BelongsToGroup, HasUlids, Immutable;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'effective_date' => 'date',
            'type' => EntryType::class,
        ];
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * @return HasOne<JournalEntry, $this>
     */
    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function totalDebitMinor(): int
    {
        return (int) $this->lines->sum('debit_minor');
    }
}
