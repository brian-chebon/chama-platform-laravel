<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Models;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\MerryGoRound\Enums\CycleStatus;
use App\Domain\MerryGoRound\Enums\OrderMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A merry-go-round cycle (SPEC §8) on a contribution schedule that pays into the pot.
 *
 * @property string $id
 * @property string $group_id
 * @property string $schedule_id
 * @property string $name
 * @property OrderMethod $order_method
 * @property CycleStatus $status
 * @property string $started_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ContributionSchedule $schedule
 * @property-read Collection<int, MgrSlot> $slots
 */
#[Fillable(['group_id', 'schedule_id', 'name', 'order_method', 'status', 'started_by'])]
class MgrCycle extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['order_method' => OrderMethod::class, 'status' => CycleStatus::class];
    }

    /**
     * @return BelongsTo<ContributionSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ContributionSchedule::class, 'schedule_id');
    }

    /**
     * @return HasMany<MgrSlot, $this>
     */
    public function slots(): HasMany
    {
        return $this->hasMany(MgrSlot::class, 'cycle_id')->orderBy('position');
    }
}
