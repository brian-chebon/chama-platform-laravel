<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Models;

use App\Domain\Approvals\Models\Approval;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\MerryGoRound\Enums\SlotStatus;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * One member's turn in a cycle (SPEC §8): the date they take the round's pot, and whether they have.
 *
 * @property string $id
 * @property string $group_id
 * @property string $cycle_id
 * @property string $member_id
 * @property int $position
 * @property Carbon $payout_on
 * @property Money $amount_minor
 * @property SlotStatus $status
 * @property Carbon|null $swapped_at
 * @property Carbon|null $paid_out_on
 * @property string|null $payout_entry_id
 * @property string|null $skip_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read MgrCycle $cycle
 * @property-read Membership $member
 */
#[Fillable(['group_id', 'cycle_id', 'member_id', 'position', 'payout_on', 'amount_minor', 'status', 'swapped_at', 'paid_out_on', 'payout_entry_id', 'skip_reason'])]
class MgrSlot extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'payout_on' => 'date',
            'amount_minor' => MoneyCast::class,
            'status' => SlotStatus::class,
            'swapped_at' => 'datetime',
            'paid_out_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<MgrCycle, $this>
     */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(MgrCycle::class, 'cycle_id');
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }

    /**
     * @return MorphMany<Approval, $this>
     */
    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'subject');
    }
}
