<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Fines;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Fines\Actions\DecideFineWaiver;
use App\Domain\Fines\Actions\RequestFineWaiver;
use App\Domain\Fines\Models\Fine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Waivers by two officials: `store` asks, `update` decides.
 */
final class FineWaiverController extends FineStepController
{
    public function store(Request $request, Fine $fine, RequestFineWaiver $waivers): RedirectResponse
    {
        Gate::authorize('waive', $fine);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->step(fn (): Approval => $waivers->handle($fine, $this->currentGroup->membership(), $reason), __('Asked to waive the fine. Another official decides.'));
    }

    public function update(Request $request, Fine $fine, DecideFineWaiver $waivers): RedirectResponse
    {
        Gate::authorize('waive', $fine);
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:255']]);
        $approval = Approval::query()
            ->where('action', ApprovalAction::FineWaiver)
            ->where('status', ApprovalStatus::Pending)
            ->where('subject_type', $fine->getMorphClass())
            ->where('subject_id', $fine->getKey())
            ->firstOrFail();
        $approve = (bool) $data['approve'];

        return $this->step(
            fn (): Approval => $waivers->handle($approval, $this->currentGroup->membership(), $approve, $data['note'] ?? null),
            $approve ? __('The fine is waived.') : __('The waiver was rejected.'),
        );
    }
}
