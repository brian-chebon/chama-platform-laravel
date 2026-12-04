<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Actions;

use App\Domain\Groups\Models\Membership;
use App\Domain\MerryGoRound\Enums\SlotStatus;
use App\Domain\MerryGoRound\Enums\SwapStatus;
use App\Domain\MerryGoRound\Exceptions\InvalidMerryGoRound;
use App\Domain\MerryGoRound\Models\MgrSlot;
use App\Domain\MerryGoRound\Models\MgrSwap;
use Illuminate\Support\Facades\DB;

/**
 * Swapping places (SPEC §8): the member asks, the other member agrees, and an official who is neither of them confirms.
 * Confirming exchanges the two slots' places and payout days.
 */
final readonly class SwapPlaces
{
    /**
     * @throws InvalidMerryGoRound
     */
    public function request(MgrSlot $from, MgrSlot $to, Membership $requester): MgrSwap
    {
        return DB::transaction(function () use ($from, $to, $requester): MgrSwap {
            [$from, $to] = $this->lockedPending($from, $to);

            if ($from->member_id !== $requester->getKey()) {
                throw InvalidMerryGoRound::because(__('You can only offer your own place.'));
            }

            if ($from->cycle_id !== $to->cycle_id || $from->is($to)) {
                throw InvalidMerryGoRound::because(__('Swap with another place in the same cycle.'));
            }

            $open = MgrSwap::query()
                ->whereIn('status', [SwapStatus::Pending, SwapStatus::Accepted])
                ->where(fn ($q) => $q->whereIn('from_slot_id', [$from->id, $to->id])->orWhereIn('to_slot_id', [$from->id, $to->id]))
                ->exists();

            if ($open) {
                throw InvalidMerryGoRound::because(__('One of these places already has a swap waiting.'));
            }

            return MgrSwap::query()->create(['from_slot_id' => $from->id, 'to_slot_id' => $to->id, 'status' => SwapStatus::Pending]);
        });
    }

    /**
     * @throws InvalidMerryGoRound
     */
    public function answer(MgrSwap $swap, Membership $member, bool $accept): MgrSwap
    {
        return DB::transaction(function () use ($swap, $member, $accept): MgrSwap {
            $locked = MgrSwap::query()->with('to')->lockForUpdate()->whereKey($swap->getKey())->firstOrFail();

            if ($locked->to->member_id !== $member->getKey()) {
                throw InvalidMerryGoRound::because(__('Only the member asked can answer.'));
            }

            if ($locked->status !== SwapStatus::Pending) {
                throw InvalidMerryGoRound::because(__('This swap has already been answered.'));
            }

            $locked->forceFill($accept
                ? ['status' => SwapStatus::Accepted, 'accepted_at' => now()]
                : ['status' => SwapStatus::Declined, 'decided_at' => now()])->save();

            return $locked;
        });
    }

    /**
     * @throws InvalidMerryGoRound
     */
    public function confirm(MgrSwap $swap, Membership $official): MgrSwap
    {
        return DB::transaction(function () use ($swap, $official): MgrSwap {
            $locked = MgrSwap::query()->lockForUpdate()->whereKey($swap->getKey())->firstOrFail();
            [$from, $to] = $this->lockedPending($locked->from()->firstOrFail(), $locked->to()->firstOrFail());

            if (! $official->isOfficial() || ! $official->isActive() || in_array($official->getKey(), [$from->member_id, $to->member_id], true)) {
                throw InvalidMerryGoRound::because(__('An official who isn\'t one of the two members confirms a swap.'));
            }

            if ($locked->status !== SwapStatus::Accepted) {
                throw InvalidMerryGoRound::because(__('Both members have to agree first.'));
            }

            // Positions are unique per cycle: park one slot at 0 while the other moves.
            [$fromPosition, $fromDate] = [$from->position, $from->payout_on->toDateString()];
            [$toPosition, $toDate] = [$to->position, $to->payout_on->toDateString()];
            $from->forceFill(['position' => 0])->save();
            $to->forceFill(['position' => $fromPosition, 'payout_on' => $fromDate, 'swapped_at' => now()])->save();
            $from->forceFill(['position' => $toPosition, 'payout_on' => $toDate, 'swapped_at' => now()])->save();

            $locked->forceFill(['status' => SwapStatus::Confirmed, 'confirmed_by' => $official->getKey(), 'decided_at' => now()])->save();

            return $locked;
        });
    }

    /**
     * @return array{MgrSlot, MgrSlot}
     */
    private function lockedPending(MgrSlot $a, MgrSlot $b): array
    {
        $slots = MgrSlot::query()->lockForUpdate()->whereKey([$a->id, $b->id])->get()->keyBy('id');
        $a = $slots->get($a->id) ?? throw InvalidMerryGoRound::because(__('No such place.'));
        $b = $slots->get($b->id) ?? throw InvalidMerryGoRound::because(__('No such place.'));

        if ($a->status !== SlotStatus::Pending || $b->status !== SlotStatus::Pending) {
            throw InvalidMerryGoRound::because(__('Only places not yet paid out can be swapped.'));
        }

        return [$a, $b];
    }
}
