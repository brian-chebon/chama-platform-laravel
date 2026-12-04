<?php

declare(strict_types=1);

namespace App\Domain\Loans\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A kind of loan a group offers (SPEC §7), such as "Emergency, 1 month" or "Development, 12 months".
 *
 * @property string $id
 * @property string $group_id
 * @property string $name
 * @property InterestMethod $interest_method
 * @property int $rate_bp
 * @property int $term_months
 * @property int $savings_multiple_bp
 * @property Money|null $fee_minor
 * @property int|null $fee_bp
 * @property int $penalty_bp
 * @property int $grace_days
 * @property int $guarantors_required
 * @property int $min_membership_months
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['group_id', 'name', 'interest_method', 'rate_bp', 'term_months', 'savings_multiple_bp', 'fee_minor', 'fee_bp', 'penalty_bp', 'grace_days', 'guarantors_required', 'min_membership_months', 'active'])]
class LoanProduct extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interest_method' => InterestMethod::class,
            'rate_bp' => 'integer',
            'term_months' => 'integer',
            'savings_multiple_bp' => 'integer',
            'fee_minor' => MoneyCast::class,
            'fee_bp' => 'integer',
            'penalty_bp' => 'integer',
            'grace_days' => 'integer',
            'guarantors_required' => 'integer',
            'min_membership_months' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Loan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class, 'product_id');
    }

    /**
     * The processing fee on $principal: the fixed amount, or the share of it rounded half up, or nothing.
     */
    public function feeFor(Money $principal): Money
    {
        return match (true) {
            $this->fee_minor instanceof Money => $this->fee_minor,
            $this->fee_bp !== null => $principal->basisPoints($this->fee_bp),
            default => Money::zero(),
        };
    }

    /**
     * The most a member with $freeSavings may owe across their open loans under this product's multiple.
     */
    public function limitFor(Money $freeSavings): Money
    {
        return $freeSavings->isPositive() ? $freeSavings->basisPoints($this->savings_multiple_bp) : Money::zero();
    }
}
