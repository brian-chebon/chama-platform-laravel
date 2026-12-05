<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reconciliation;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Payments\Actions\DecideIssueResolution;
use App\Domain\Payments\Actions\RequestIssueResolution;
use App\Domain\Payments\Enums\IssueOutcome;
use App\Domain\Payments\Models\ReconciliationIssue;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Closing an issue that isn't an allocation, by two officials (SPEC §10, ADR 0011): `store` proposes, `update`
 * decides.
 */
final class IssueResolutionController extends ReconciliationStepController
{
    public function store(Request $request, ReconciliationIssue $issue, RequestIssueResolution $resolutions): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::enum(IssueOutcome::class)],
            'reason' => ['required', 'string', 'max:255'],
            'receipt' => ['nullable', 'string', 'max:32'],
            'paid_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $paidOn = isset($data['paid_on']) ? CarbonImmutable::parse($data['paid_on'], $this->currentGroup->get()->timezone) : null;

        return $this->step(
            fn (): Approval => $resolutions->handle(
                $issue,
                $this->currentGroup->membership(),
                IssueOutcome::from($data['outcome']),
                $data['reason'],
                $data['receipt'] ?? null,
                $paidOn,
            ),
            __('Asked to close the issue. Another official approves it.'),
        );
    }

    public function update(Request $request, ReconciliationIssue $issue, DecideIssueResolution $resolutions): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:255']]);
        $approval = Approval::query()
            ->where('action', ApprovalAction::IssueResolution)
            ->where('status', ApprovalStatus::Pending)
            ->where('subject_type', $issue->getMorphClass())
            ->where('subject_id', $issue->getKey())
            ->firstOrFail();
        $approve = (bool) $data['approve'];

        return $this->step(
            fn (): Approval => $resolutions->handle($approval, $this->currentGroup->membership(), $approve, $data['note'] ?? null),
            $approve ? __('The issue is closed.') : __('The request was rejected; the issue stays open.'),
        );
    }
}
