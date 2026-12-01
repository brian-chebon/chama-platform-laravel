<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Ledger\Concerns\Immutable;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One side of a posting. Exactly one of debit_minor and credit_minor is positive; the other is 0.
 *
 * @property string $id
 * @property string $group_id
 * @property string $journal_entry_id
 * @property string $account_id
 * @property string|null $member_id
 * @property int $debit_minor
 * @property int $credit_minor
 * @property string|null $memo
 * @property-read JournalEntry $entry
 * @property-read Account $account
 * @property-read Membership|null $member
 */
#[Fillable(['group_id', 'journal_entry_id', 'account_id', 'member_id', 'debit_minor', 'credit_minor', 'memo'])]
#[WithoutTimestamps]
class JournalLine extends Model
{
    use BelongsToGroup, HasUlids, Immutable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'debit_minor' => 'integer',
            'credit_minor' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }

    /**
     * Debit minus credit: positive for a debit line, negative for a credit line.
     */
    public function signedAmount(): Money
    {
        return Money::ofMinor($this->debit_minor - $this->credit_minor);
    }
}
