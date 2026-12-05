<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Payments\Enums\C2bReceiptStatus;
use App\Domain\Payments\Enums\ReconciliationIssueStatus;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Enums\ReconciliationTrigger;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Gateway\GatewayUnavailable;
use App\Domain\Payments\Gateway\MpesaAccount;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Payments\Models\ReconciliationRun;
use App\Domain\Payments\MpesaAccounts;
use App\Domain\Shared\DomainRuleViolation;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Checks the current group's M-Pesa payments against its books (SPEC §10, ADR 0011). Nightly at 02:00 EAT, and when
 * an official asks.
 *
 * 1. Prompts still pending 10 minutes after they were sent are asked about again, and settled if Safaricom knows.
 * 2. Issues are raised for what officials must decide: payments held in 2900, prompts still pending after a day,
 *    paid prompts without a receipt, and amounts other than the one asked for.
 * 3. Issues whose cause has gone (a late callback settled the prompt, say) are closed.
 * 4. 2900 in the ledger is compared with the payments the records say are waiting there.
 *
 * Nothing here moves money on a guess: settling follows Safaricom's answer, and everything else waits for two officials.
 */
final readonly class ReconcilePayments
{
    public const int REQUERY_AFTER_MINUTES = 10;

    public const int STUCK_AFTER_HOURS = 24;

    /** A night's re-queries per group; anything beyond waits for the next run. */
    public const int REQUERY_LIMIT = 200;

    public function __construct(
        private PaymentGateway $gateway,
        private MpesaAccounts $accounts,
        private SettleStkRequest $settle,
        private LedgerService $ledger,
    ) {}

    public function handle(ReconciliationTrigger $trigger, ?Membership $requestedBy = null): ReconciliationRun
    {
        $run = ReconciliationRun::query()->create([
            'trigger' => $trigger,
            'requested_by' => $requestedBy?->getKey(),
            'requeried' => 0,
            'settled' => 0,
            'unreachable' => 0,
            'issues_opened' => 0,
            'issues_closed' => 0,
            'suspense_ledger_minor' => Money::zero(),
            'suspense_records_minor' => Money::zero(),
            'started_at' => now(),
        ]);

        $this->requery($run);
        $opened = $this->raiseIssues();
        $closed = $this->closeClearedIssues();
        [$ledger, $records] = $this->suspense();

        $run->forceFill([
            'suspense_ledger_minor' => $ledger,
            'suspense_records_minor' => $records,
        ]);
        [$suspenseOpened, $suspenseClosed] = $this->checkSuspense($run);

        $run->forceFill([
            'issues_opened' => $opened + $suspenseOpened,
            'issues_closed' => $closed + $suspenseClosed,
            'finished_at' => now(),
        ])->save();

        return $run;
    }

    private function requery(ReconciliationRun $run): void
    {
        $due = MpesaStkRequest::query()
            ->where('status', StkStatus::Pending)
            ->whereNotNull('checkout_request_id')
            ->where('created_at', '<=', now()->subMinutes(self::REQUERY_AFTER_MINUTES))
            ->oldest()
            ->limit(self::REQUERY_LIMIT)
            ->get();

        if ($due->isEmpty()) {
            return;
        }

        try {
            $account = $this->accounts->forCurrentGroup();
        } catch (DomainRuleViolation) {
            // No paybill set up any more: nobody to ask. The prompts stay pending and become stuck issues.
            $run->unreachable = $due->count();

            return;
        }

        foreach ($due as $request) {
            $this->requeryOne($run, $request, $account);
        }
    }

    private function requeryOne(ReconciliationRun $run, MpesaStkRequest $request, MpesaAccount $account): void
    {
        try {
            $outcome = $this->gateway->queryStatus($account, (string) $request->checkout_request_id);
        } catch (GatewayUnavailable) {
            // Safaricom unreachable or refusing: try again on the next run.
            $run->unreachable++;

            return;
        }

        $request->increment('queries');
        $run->requeried++;

        if (! $this->settle->handle($request, $outcome)->isPending()) {
            $run->settled++;
        }
    }

    /**
     * Raises every issue the records call for. Raising is idempotent, so this also repairs an issue that was missed.
     */
    private function raiseIssues(): int
    {
        $opened = 0;
        $raise = function (ReconciliationIssueType $type, Model $subject) use (&$opened): void {
            if (ReconciliationIssue::raise($type, $subject)->wasRecentlyCreated) {
                $opened++;
            }
        };

        foreach (MpesaC2bReceipt::query()->where('status', C2bReceiptStatus::Unallocated)->lazyById() as $receipt) {
            $raise(ReconciliationIssueType::UnallocatedReceipt, $receipt);
        }

        $paid = fn (): Builder => MpesaStkRequest::query()->where('status', StkStatus::Paid);

        foreach ($paid()->whereNull('contribution_id')->whereNotNull('journal_entry_id')->lazyById() as $request) {
            $raise(ReconciliationIssueType::UnmatchedPrompt, $request);
        }

        foreach ($paid()->whereNull('mpesa_receipt')->lazyById() as $request) {
            $raise(ReconciliationIssueType::MissingReceipt, $request);
        }

        foreach ($paid()->whereColumn('paid_amount_minor', '!=', 'amount_minor')->lazyById() as $request) {
            $raise(ReconciliationIssueType::AmountMismatch, $request);
        }

        $stuck = MpesaStkRequest::query()
            ->where('status', StkStatus::Pending)
            ->where('created_at', '<=', now()->subHours(self::STUCK_AFTER_HOURS));

        foreach ($stuck->lazyById() as $request) {
            $raise(ReconciliationIssueType::StuckPrompt, $request);
        }

        return $opened;
    }

    /**
     * Closes issues whose cause is gone without anyone deciding: a prompt settled by a late callback or query, a
     * receipt filled in by a late callback.
     */
    private function closeClearedIssues(): int
    {
        $closed = 0;
        $issues = ReconciliationIssue::query()
            ->where('status', ReconciliationIssueStatus::Open)
            ->whereIn('type', [ReconciliationIssueType::StuckPrompt, ReconciliationIssueType::MissingReceipt])
            ->with('subject')
            ->lazyById();

        foreach ($issues as $issue) {
            $request = $issue->subject;

            if (! $request instanceof MpesaStkRequest) {
                continue;
            }

            $cleared = match ($issue->type) {
                ReconciliationIssueType::StuckPrompt => ! $request->isPending(),
                default => $request->mpesa_receipt !== null,
            };

            if ($cleared) {
                $issue->close($issue->type === ReconciliationIssueType::StuckPrompt ? 'settled by M-Pesa' : 'receipt from a late callback');
                $closed++;
            }
        }

        return $closed;
    }

    /**
     * @return array{Money, Money} 2900 in the ledger, and the sum of the payments recorded as waiting there
     */
    private function suspense(): array
    {
        $receipts = (int) MpesaC2bReceipt::query()->where('status', C2bReceiptStatus::Unallocated)->sum('amount_minor');
        $prompts = (int) MpesaStkRequest::query()
            ->where('status', StkStatus::Paid)
            ->whereNull('contribution_id')
            ->whereNotNull('journal_entry_id')
            ->sum('paid_amount_minor');

        return [$this->ledger->balance(AccountCode::UnallocatedReceipts), Money::ofMinor($receipts + $prompts)];
    }

    /**
     * One open suspense issue at most: a new difference replaces the old issue, and agreement closes it.
     *
     * @return array{int, int} issues opened and closed
     */
    private function checkSuspense(ReconciliationRun $run): array
    {
        $difference = $run->suspenseDifference();
        $open = ReconciliationIssue::query()
            ->where('type', ReconciliationIssueType::SuspenseMismatch)
            ->where('status', ReconciliationIssueStatus::Open)
            ->with('subject')
            ->get();

        $same = $open->first(fn (ReconciliationIssue $issue): bool => $issue->subject instanceof ReconciliationRun
            && $issue->subject->suspenseDifference()->equals($difference));

        if ($same instanceof ReconciliationIssue) {
            return [0, 0];
        }

        foreach ($open as $issue) {
            $issue->close($difference->isZero() ? 'the ledger and the records agree again' : 'replaced by a newer difference');
        }

        if ($difference->isZero()) {
            return [0, $open->count()];
        }

        $run->save();
        ReconciliationIssue::raise(ReconciliationIssueType::SuspenseMismatch, $run);

        return [1, $open->count()];
    }
}
