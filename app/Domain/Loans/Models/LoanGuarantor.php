<?php

declare(strict_types=1);

namespace App\Domain\Loans\Models;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Loans\Enums\GuaranteeStatus;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member's pledge towards someone else's loan (SPEC §7). Once accepted, and while the loan is open, that much of the
 * guarantor's savings is locked.
 *
 * @property string $id
 * @property string $group_id
 * @property string $loan_id
 * @property string $guarantor_id
 * @property Money $amount_minor
 * @property GuaranteeStatus $status
 * @property Carbon|null $responded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Loan $loan
 * @property-read Membership $guarantor
 */
#[Fillable(['group_id', 'loan_id', 'guarantor_id', 'amount_minor', 'status', 'responded_at'])]
class LoanGuarantor extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => MoneyCast::class,
            'status' => GuaranteeStatus::class,
            'responded_at' => 'datetime',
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
    public function guarantor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'guarantor_id');
    }
}
