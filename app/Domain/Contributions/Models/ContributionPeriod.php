<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One due date of a schedule. What each member is expected to pay for it is the schedule amount or their override.
 *
 * @property string $id
 * @property string $group_id
 * @property string $schedule_id
 * @property Carbon $starts_on
 * @property Carbon $due_on
 * @property string $label
 * @property-read ContributionSchedule $schedule
 */
#[Fillable(['group_id', 'schedule_id', 'starts_on', 'due_on', 'label'])]
class ContributionPeriod extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'due_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<ContributionSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ContributionSchedule::class, 'schedule_id');
    }
}
