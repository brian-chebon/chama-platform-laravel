<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\MerryGoRound\Enums\SwapStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request to swap places (SPEC §8): the member in [from] asks the member in [to]; an official confirms.
 *
 * @property string $id
 * @property string $group_id
 * @property string $from_slot_id
 * @property string $to_slot_id
 * @property SwapStatus $status
 * @property Carbon|null $accepted_at
 * @property string|null $confirmed_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read MgrSlot $from
 * @property-read MgrSlot $to
 */
#[Fillable(['group_id', 'from_slot_id', 'to_slot_id', 'status', 'accepted_at', 'confirmed_by', 'decided_at'])]
class MgrSwap extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => SwapStatus::class, 'accepted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<MgrSlot, $this>
     */
    public function from(): BelongsTo
    {
        return $this->belongsTo(MgrSlot::class, 'from_slot_id');
    }

    /**
     * @return BelongsTo<MgrSlot, $this>
     */
    public function to(): BelongsTo
    {
        return $this->belongsTo(MgrSlot::class, 'to_slot_id');
    }
}
