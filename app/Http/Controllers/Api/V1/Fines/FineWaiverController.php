<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fines;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Fines\Actions\DecideFineWaiver;
use App\Domain\Fines\Actions\RequestFineWaiver;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\FineResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;

/**
 * Waivers by two officials (SPEC §6, ADR 0009): `store` asks, `update` decides.
 */
#[Group('Fines')]
final class FineWaiverController extends Controller
{
    #[Endpoint('Ask to waive a fine', 'Officials only, for a fine nothing has been paid on. A different official decides.')]
    #[BodyParam('reason', 'string', 'Why, for the deciding official.', example: 'She was in hospital; the chair confirmed.')]
    public function store(Request $request, Fine $fine, CurrentGroup $currentGroup, RequestFineWaiver $waivers): FineResource
    {
        Gate::authorize('waive', $fine);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        $waivers->handle($fine, $currentGroup->membership(), $reason);

        return $this->fresh($fine);
    }

    #[Endpoint('Decide a waiver', 'A different official from the one who asked. Approving reverses the charge in the ledger.')]
    #[BodyParam('approve', 'boolean', 'Approve or reject.', example: true)]
    #[BodyParam('note', 'string', 'Optional.', required: false, example: 'No-example')]
    public function update(Request $request, Fine $fine, CurrentGroup $currentGroup, DecideFineWaiver $waivers): FineResource
    {
        Gate::authorize('waive', $fine);
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:255']]);
        $approval = Approval::query()
            ->where('action', ApprovalAction::FineWaiver)
            ->where('status', ApprovalStatus::Pending)
            ->where('subject_type', $fine->getMorphClass())
            ->where('subject_id', $fine->getKey())
            ->firstOrFail();
        $waivers->handle($approval, $currentGroup->membership(), (bool) $data['approve'], $data['note'] ?? null);

        return $this->fresh($fine);
    }

    private function fresh(Fine $fine): FineResource
    {
        $resource = new FineResource($fine->refresh()->load(FineController::DETAIL));
        $resource->pendingWaiver = Approval::query()->with('maker.user')
            ->where('action', ApprovalAction::FineWaiver)->where('status', ApprovalStatus::Pending)
            ->where('subject_id', $fine->getKey())->first();

        return $resource;
    }
}
