<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Enums\IssueOutcome;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Exceptions\IssueNotResolvable;
use App\Domain\Payments\Gateway\StkOutcome;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Payments\ReceiptCodes;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A second official approves or rejects how an issue is closed (SPEC §10, ADR 0011). Approving does it in the same
 * transaction as the decision:
 *
 * - paid: settles the stuck prompt with the receipt, which counts the money as the member's contribution;
 * - not paid: marks the stuck prompt failed;
 * - receipt: puts the receipt on the prompt that a status query settled;
 * - acknowledge: closes the issue with the maker's reason as the explanation.
 *
 * Anything the decision depends on is checked again, since M-Pesa may have settled the prompt meanwhile.
 */
final readonly class DecideIssueResolution
{
    public function __construct(
        private TwoOfficials $twoOfficials,
        private SettleStkRequest $settle,
        private ReceiptCodes $receipts,
        private CurrentGroup $currentGroup,
    ) {}

    /**
     * @throws ApprovalRefused
     * @throws IssueNotResolvable
     */
    public function handle(Approval $approval, Membership $checker, bool $approve, ?string $note = null): Approval
    {
        if ($approval->action !== ApprovalAction::IssueResolution) {
            throw new InvalidArgumentException("Approval {$approval->getKey()} is not an issue resolution.");
        }

        return $this->twoOfficials->decide($approval, $checker, $approve, $note, function (Approval $approval): void {
            $issue = ReconciliationIssue::query()->lockForUpdate()->whereKey($approval->subject_id)->firstOrFail();

            if (! $issue->isOpen()) {
                throw IssueNotResolvable::notOpen();
            }

            $outcome = IssueOutcome::from($approval->details['outcome'] ?? '');
            $receipt = $approval->details['receipt'] ?? null;

            match ($outcome) {
                IssueOutcome::Paid => $this->paid($issue, (string) $receipt, (string) ($approval->details['paid_on'] ?? '')),
                IssueOutcome::NotPaid => $this->notPaid($issue),
                IssueOutcome::Receipt => $this->receipt($issue, (string) $receipt),
                IssueOutcome::Acknowledge => null,
            };

            $issue->close($receipt === null ? $outcome->value : "{$outcome->value}: {$receipt}");
        });
    }

    private function paid(ReconciliationIssue $issue, string $receipt, string $paidOn): void
    {
        $request = $this->pendingPrompt($issue);
        $paidAt = CarbonImmutable::parse($paidOn, $this->currentGroup->get()->timezone)->startOfDay();

        $this->settle->handle($request, StkOutcome::paid(
            (string) $request->checkout_request_id,
            $this->receipts->unused($receipt),
            paidAt: $paidAt,
            resultDesc: 'Paid, confirmed by two officials from the M-Pesa statement.',
        ));
    }

    private function notPaid(ReconciliationIssue $issue): void
    {
        $this->pendingPrompt($issue)->forceFill([
            'status' => StkStatus::Failed,
            'result_desc' => 'Not paid, confirmed by two officials.',
            'settled_at' => now(),
        ])->save();
    }

    private function receipt(ReconciliationIssue $issue, string $receipt): void
    {
        $request = $this->prompt($issue);

        if ($request->mpesa_receipt !== null) {
            throw IssueNotResolvable::settledMeanwhile();
        }

        $request->forceFill(['mpesa_receipt' => $this->receipts->unused($receipt)])->save();
    }

    private function pendingPrompt(ReconciliationIssue $issue): MpesaStkRequest
    {
        $request = $this->prompt($issue);

        if (! $request->isPending()) {
            throw IssueNotResolvable::settledMeanwhile();
        }

        return $request;
    }

    private function prompt(ReconciliationIssue $issue): MpesaStkRequest
    {
        return MpesaStkRequest::query()->lockForUpdate()->whereKey($issue->subject_id)->firstOrFail();
    }
}
