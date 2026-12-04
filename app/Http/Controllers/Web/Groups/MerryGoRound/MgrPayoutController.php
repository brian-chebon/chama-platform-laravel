<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\MerryGoRound;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\MerryGoRound\Actions\PayOutSlot;
use App\Domain\MerryGoRound\Models\MgrSlot;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Payouts by two officials, and skipping a place (SPEC §8). `store` asks, `update` decides, `destroy` skips.
 */
final class MgrPayoutController extends MgrStepController
{
    public function store(Request $request, MgrSlot $slot, PayOutSlot $payouts): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->step(
            fn (): Approval => $payouts->request($slot, $this->currentGroup->membership(), $reason),
            __('Asked for the payout. Another official approves it.'),
        );
    }

    public function update(Request $request, MgrSlot $slot, PayOutSlot $payouts): RedirectResponse
    {
        $data = $request->validate([
            'approve' => ['required', 'boolean'],
            'method' => ['required', 'in:cash,mpesa'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $approval = Approval::query()
            ->where('action', ApprovalAction::MgrPayout)
            ->where('status', ApprovalStatus::Pending)
            ->where('subject_type', $slot->getMorphClass())
            ->where('subject_id', $slot->getKey())
            ->firstOrFail();
        $approve = (bool) $data['approve'];

        return $this->step(
            fn (): Approval => $payouts->decide(
                $approval,
                $this->currentGroup->membership(),
                $approve,
                PaymentMethod::from($data['method']),
                CarbonImmutable::parse($data['paid_on'], $this->currentGroup->get()->timezone),
                $data['note'] ?? null,
            ),
            $approve ? __('Paid out.') : __('The payout was rejected.'),
        );
    }

    public function destroy(Request $request, MgrSlot $slot, PayOutSlot $payouts): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->step(fn (): MgrSlot => $payouts->skip($slot, $this->currentGroup->membership(), $reason), __('The place was skipped.'));
    }
}
