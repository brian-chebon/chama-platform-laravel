<?php

declare(strict_types=1);

namespace App\Domain\Fines\Models;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A group's rule for when to fine and how much (SPEC §6): a fixed amount, or for late contributions a share of what the
 * period expected from the member.
 *
 * @property string $id
 * @property string $group_id
 * @property string $name
 * @property FineRuleType $type
 * @property Money|null $amount_minor
 * @property int|null $rate_bp
 * @property string|null $schedule_id
 * @property int $grace_days
 * @property Carbon $starts_on
 * @property Carbon|null $applied_through
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ContributionSchedule|null $schedule
 */
#[Fillable(['group_id', 'name', 'type', 'amount_minor', 'rate_bp', 'schedule_id', 'grace_days', 'starts_on', 'applied_through', 'active'])]
class FineRule extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FineRuleType::class,
            'amount_minor' => MoneyCast::class,
            'rate_bp' => 'integer',
            'grace_days' => 'integer',
            'starts_on' => 'date',
            'applied_through' => 'date',
            'active' => 'boolean',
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
     * @return HasMany<Fine, $this>
     */
    public function fines(): HasMany
    {
        return $this->hasMany(Fine::class, 'rule_id');
    }

    /**
     * The fine for one breach: the fixed amount, or the rate applied to what was due (HALF_UP, SPEC §5).
     */
    public function amountFor(Money $due): Money
    {
        return $this->amount_minor ?? $due->basisPoints((int) $this->rate_bp);
    }
}
