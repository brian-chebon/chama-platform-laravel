<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A member's own amount for a schedule, such as a reduced rate agreed by the group.
 *
 * @property string $id
 * @property string $group_id
 * @property string $schedule_id
 * @property string $member_id
 * @property Money $amount_minor
 */
#[Fillable(['group_id', 'schedule_id', 'member_id', 'amount_minor'])]
class ContributionScheduleOverride extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount_minor' => MoneyCast::class];
    }
}
