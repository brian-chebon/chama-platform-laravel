<?php

declare(strict_types=1);

namespace App\Domain\Loans\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One row of a disbursed loan's schedule (SPEC §7), with what has been paid against it.
 *
 * @property string $id
 * @property string $group_id
 * @property string $loan_id
 * @property int $number
 * @property Carbon $due_on
 * @property Money $principal_minor
 * @property Money $interest_minor
 * @property Money $penalty_minor
 * @property Carbon|null $penalty_charged_on
 * @property Money $principal_paid_minor
 * @property Money $interest_paid_minor
 * @property Money $penalty_paid_minor
 * @property Carbon|null $paid_on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Loan $loan
 */
#[Fillable(['group_id', 'loan_id', 'number', 'due_on', 'principal_minor', 'interest_minor', 'penalty_minor', 'penalty_charged_on', 'principal_paid_minor', 'interest_paid_minor', 'penalty_paid_minor', 'paid_on'])]
class LoanInstallment extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'due_on' => 'date',
            'principal_minor' => MoneyCast::class,
            'interest_minor' => MoneyCast::class,
            'penalty_minor' => MoneyCast::class,
            'penalty_charged_on' => 'date',
            'principal_paid_minor' => MoneyCast::class,
            'interest_paid_minor' => MoneyCast::class,
            'penalty_paid_minor' => MoneyCast::class,
            'paid_on' => 'date',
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
     * The scheduled payment: principal plus interest, without any penalty.
     */
    public function scheduled(): Money
    {
        return $this->principal_minor->plus($this->interest_minor);
    }

    /**
     * Principal and interest not yet paid: what a penalty is worked out on.
     */
    public function overdueBase(): Money
    {
        return $this->scheduled()->minus($this->principal_paid_minor)->minus($this->interest_paid_minor);
    }

    /**
     * Everything still owed on this row, the penalty included.
     */
    public function owed(): Money
    {
        return $this->overdueBase()->plus($this->penalty_minor)->minus($this->penalty_paid_minor);
    }

    public function isPaid(): bool
    {
        return $this->owed()->isZero();
    }
}
