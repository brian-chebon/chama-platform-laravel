<?php

declare(strict_types=1);

namespace App\Domain\Loans\Models;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment towards a loan and how it was split (SPEC §7): penalties, then interest, then principal.
 *
 * @property string $id
 * @property string $group_id
 * @property string $loan_id
 * @property string $member_id
 * @property Money $amount_minor
 * @property Money $penalty_minor
 * @property Money $interest_minor
 * @property Money $principal_minor
 * @property PaymentMethod $method
 * @property Carbon $received_on
 * @property bool $from_suspense
 * @property string|null $journal_entry_id
 * @property string|null $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Loan $loan
 * @property-read Membership $member
 */
#[Fillable(['group_id', 'loan_id', 'member_id', 'amount_minor', 'penalty_minor', 'interest_minor', 'principal_minor', 'method', 'received_on', 'from_suspense', 'journal_entry_id', 'recorded_by'])]
class LoanRepayment extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => MoneyCast::class,
            'penalty_minor' => MoneyCast::class,
            'interest_minor' => MoneyCast::class,
            'principal_minor' => MoneyCast::class,
            'method' => PaymentMethod::class,
            'received_on' => 'date',
            'from_suspense' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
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
}
