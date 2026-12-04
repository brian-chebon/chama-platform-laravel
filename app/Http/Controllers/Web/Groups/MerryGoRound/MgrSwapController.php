<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\MerryGoRound;

use App\Domain\MerryGoRound\Actions\SwapPlaces;
use App\Domain\MerryGoRound\Models\MgrSlot;
use App\Domain\MerryGoRound\Models\MgrSwap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Swapping places (SPEC §8): `store` asks, `update` answers (the other member) or confirms (an official).
 */
final class MgrSwapController extends MgrStepController
{
    public function store(Request $request, SwapPlaces $swaps): RedirectResponse
    {
        $data = $request->validate(['from_slot_id' => ['required', 'string', 'size:26'], 'to_slot_id' => ['required', 'string', 'size:26']]);
        $from = MgrSlot::query()->find((string) $data['from_slot_id']) ?? throw ValidationException::withMessages(['mgr' => __('No such place.')]);
        $to = MgrSlot::query()->find((string) $data['to_slot_id']) ?? throw ValidationException::withMessages(['mgr' => __('No such place.')]);

        return $this->step(fn (): MgrSwap => $swaps->request($from, $to, $this->currentGroup->membership()), __('Asked. The other member answers, then an official confirms.'));
    }

    public function update(Request $request, MgrSwap $swap, SwapPlaces $swaps): RedirectResponse
    {
        $step = $request->validate(['step' => ['required', 'in:accept,decline,confirm']])['step'];
        $me = $this->currentGroup->membership();

        return match ($step) {
            'confirm' => $this->step(fn (): MgrSwap => $swaps->confirm($swap, $me), __('The two members have swapped places.')),
            default => $this->step(fn (): MgrSwap => $swaps->answer($swap, $me, $step === 'accept'), $step === 'accept' ? __('Agreed. An official confirms the swap.') : __('You declined the swap.')),
        };
    }
}
