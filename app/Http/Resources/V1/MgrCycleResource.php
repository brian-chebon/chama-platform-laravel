<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\MerryGoRound\Enums\SwapStatus;
use App\Domain\MerryGoRound\Models\MgrCycle;
use App\Domain\MerryGoRound\Models\MgrSlot;
use App\Domain\MerryGoRound\Models\MgrSwap;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A merry-go-round cycle with its order, payout days and who has been paid (SPEC §8). `swaps` lists the swap requests
 * still open in the cycle.
 *
 * @mixin MgrCycle
 */
final class MgrCycleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $slots = $this->slots;
        $open = MgrSwap::query()
            ->whereIn('status', [SwapStatus::Pending, SwapStatus::Accepted])
            ->whereIn('from_slot_id', $slots->pluck('id'))
            ->get();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status->value,
            'order_method' => $this->order_method->value,
            'schedule' => ['id' => $this->schedule_id, 'name' => $this->schedule->name, 'amount' => $this->schedule->amount_minor],
            'slots' => $slots->map(fn (MgrSlot $s): array => [
                'id' => $s->id,
                'position' => $s->position,
                'member' => ['id' => $s->member_id, 'member_no' => $s->member->member_no, 'name' => $s->member->user->name],
                'payout_on' => $s->payout_on->toDateString(),
                'amount' => $s->amount_minor,
                'status' => $s->status->value,
                'swapped' => $s->swapped_at !== null,
                'paid_out_on' => $s->paid_out_on?->toDateString(),
            ])->values(),
            'swaps' => $open->map(fn (MgrSwap $w): array => [
                'id' => $w->id,
                'from_slot_id' => $w->from_slot_id,
                'to_slot_id' => $w->to_slot_id,
                'status' => $w->status->value,
            ])->values(),
        ];
    }
}
