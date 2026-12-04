<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Models;

use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\MerryGoRound\Models\MgrCycle;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use App\Domain\Sync\Syncs;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What members are expected to pay, and how often (SPEC §6). Members can have their own amount through an override.
 *
 * @property string $id
 * @property string $group_id
 * @property string $name
 * @property Money $amount_minor
 * @property Frequency $frequency
 * @property int|null $due_day ISO weekday (1 = Monday) for weekly and biweekly, day of month for monthly
 * @property string $account_code
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, ContributionScheduleOverride> $overrides
 * @property-read Collection<int, ContributionPeriod> $periods
 */
#[Fillable(['group_id', 'name', 'amount_minor', 'frequency', 'due_day', 'account_code', 'starts_on', 'ends_on', 'active'])]
class ContributionSchedule extends Model
{
    use BelongsToGroup, HasUlids, Syncs;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => MoneyCast::class,
            'frequency' => Frequency::class,
            'due_day' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ContributionScheduleOverride, $this>
     */
    public function overrides(): HasMany
    {
        return $this->hasMany(ContributionScheduleOverride::class, 'schedule_id');
    }

    /**
     * @return HasMany<ContributionPeriod, $this>
     */
    public function periods(): HasMany
    {
        return $this->hasMany(ContributionPeriod::class, 'schedule_id');
    }

    /**
     * @return HasMany<Contribution, $this>
     */
    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class, 'schedule_id');
    }

    /**
     * Merry-go-round cycles running on this schedule (SPEC §8).
     *
     * @return HasMany<MgrCycle, $this>
     */
    public function mgrCycles(): HasMany
    {
        return $this->hasMany(MgrCycle::class, 'schedule_id');
    }

    public function account(): AccountCode
    {
        return AccountCode::from($this->account_code);
    }

    /**
     * The amount this member owes each period: their override, or the schedule amount.
     */
    public function amountFor(Membership $member): Money
    {
        $override = $this->relationLoaded('overrides')
            ? $this->overrides->firstWhere('member_id', $member->getKey())
            : $this->overrides()->where('member_id', $member->getKey())->first();

        return $override->amount_minor ?? $this->amount_minor;
    }
}
