<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Fines\Actions\PayFine;
use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Loans\Actions\RecordLoanRepayment;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\Loan;
use App\Domain\Notifications\Messages\PaymentConfirmed;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Events\PaymentConfirmed as PaymentConfirmedLive;
use App\Domain\Payments\Events\PaymentFailed;
use App\Domain\Payments\Gateway\StkOutcome;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Applies a callback or status-query result to a prompt, once (SPEC §10, CLAUDE.md rule 4).
 *
 * - The row is locked, so a callback and a query arriving together can't both settle it.
 * - Paid is final: a repeated callback changes nothing. The contribution's idempotency key is the CheckoutRequestID,
 *   and the receipt is unique, so the money is never counted twice.
 * - Failed can still become paid: a late callback saying the money arrived wins over a query that gave up.
 * - Paid money is a contribution (Dr 1000, Cr the schedule's account), a fine payment (Cr 1200) or a loan repayment
 *   (penalty, interest, then principal), whichever the prompt was for. If that is refused because the member left,
 *   the schedule closed, or the fine or loan was settled another way while the prompt was open, the money is still
 *   real: it goes to 2900 unallocated receipts and a reconciliation issue asks two officials to allocate it.
 * - A status query reports no receipt. When the callback comes after all, its receipt fills the gap; the money
 *   doesn't move again.
 * - An amount other than the one asked for is counted as Safaricom reports it, and flagged for the officials.
 */
final readonly class SettleStkRequest
{
    public function __construct(
        private RecordContribution $recordContribution,
        private PayFine $payFine,
        private RecordLoanRepayment $repayLoan,
        private LedgerService $ledger,
        private CurrentGroup $currentGroup,
        private Notifier $notifier,
    ) {}

    public function handle(MpesaStkRequest $request, StkOutcome $outcome): MpesaStkRequest
    {
        return DB::transaction(function () use ($request, $outcome): MpesaStkRequest {
            $locked = MpesaStkRequest::query()->lockForUpdate()->whereKey($request->getKey())->firstOrFail();

            if ($locked->status === StkStatus::Paid) {
                return $this->fillMissingReceipt($locked, $outcome);
            }

            if ($outcome->status === StkStatus::Pending) {
                return $locked;
            }

            if ($outcome->status === StkStatus::Failed) {
                if ($locked->isPending()) {
                    $locked->forceFill([
                        'status' => StkStatus::Failed,
                        'result_code' => $outcome->resultCode,
                        'result_desc' => $outcome->resultDesc,
                        'settled_at' => now(),
                    ])->save();
                    $this->notifier->live(new PaymentFailed($locked));
                }

                return $locked;
            }

            return $this->pay($locked, $outcome);
        });
    }

    private function pay(MpesaStkRequest $request, StkOutcome $outcome): MpesaStkRequest
    {
        $timezone = $this->currentGroup->get()->timezone;
        $amount = $outcome->amount ?? $request->amount_minor;
        $paidAt = $outcome->paidAt ?? CarbonImmutable::now($timezone);
        $receivedOn = $paidAt->setTimezone($timezone)->startOfDay();
        $key = "mpesa-stk:{$request->checkout_request_id}";
        $unmatched = false;

        try {
            $posted = $this->post($request, $amount, $receivedOn, $key);
        } catch (InvalidContribution|InvalidFine|InvalidLoan) {
            $entry = $this->ledger->post(new EntryData(
                type: EntryType::UnmatchedReceipt,
                description: "M-Pesa prompt for member {$request->member->member_no} could not be counted as a {$request->purpose()} payment",
                lines: [
                    LineData::debit(AccountCode::MpesaPaybill, $amount),
                    LineData::credit(AccountCode::UnallocatedReceipts, $amount),
                ],
                effectiveDate: $receivedOn,
                idempotencyKey: $key,
                source: $request,
            ));
            $posted = ['journal_entry_id' => $entry->getKey()];
            $unmatched = true;
        }

        $request->forceFill([
            ...$posted,
            'status' => StkStatus::Paid,
            'result_code' => '0',
            'result_desc' => $outcome->resultDesc,
            'mpesa_receipt' => $outcome->receipt ?? $request->mpesa_receipt,
            'paid_amount_minor' => $amount,
            // Eloquent writes a date's wall-clock time as it is, so convert from Nairobi to the app's zone first.
            'paid_at' => $paidAt->setTimezone(config()->string('app.timezone')),
            'settled_at' => now(),
        ])->save();

        // The payer's screen hears at once, matched or not: their money arrived either way.
        $this->notifier->live(new PaymentConfirmedLive($request));

        if ($unmatched) {
            ReconciliationIssue::raise(ReconciliationIssueType::UnmatchedPrompt, $request);
        } else {
            $group = $this->currentGroup->get();
            $this->notifier->send($request->member->user, new PaymentConfirmed(
                $group->id, $group->name, $amount->format(), $request->purposeName(), $request->mpesa_receipt,
            ));
        }

        if (! $amount->equals($request->amount_minor)) {
            ReconciliationIssue::raise(ReconciliationIssueType::AmountMismatch, $request);
        }

        return $request;
    }

    /**
     * Counts the money as what the prompt was for.
     *
     * @return array{contribution_id?: string, journal_entry_id: string|null}
     *
     * @throws InvalidContribution|InvalidFine|InvalidLoan
     */
    private function post(MpesaStkRequest $request, Money $amount, CarbonImmutable $receivedOn, string $key): array
    {
        if ($request->fine instanceof Fine) {
            return ['journal_entry_id' => $this->payFine->handle($request->fine, $amount, PaymentMethod::Mpesa, $receivedOn, null, $key)->journal_entry_id];
        }

        if ($request->loan instanceof Loan) {
            return ['journal_entry_id' => $this->repayLoan->handle($request->loan, $amount, PaymentMethod::Mpesa, $receivedOn)->journal_entry_id];
        }

        $schedule = $request->schedule ?? throw new LogicException("Prompt {$request->id} pays for nothing.");
        $contribution = $this->recordContribution->handle($request->member, $schedule, $amount, PaymentMethod::Mpesa, $receivedOn, idempotencyKey: $key);

        return ['contribution_id' => $contribution->getKey(), 'journal_entry_id' => $contribution->journal_entry_id];
    }

    /**
     * A callback after a status query already settled the prompt: keep its receipt, which the query couldn't give.
     */
    private function fillMissingReceipt(MpesaStkRequest $request, StkOutcome $outcome): MpesaStkRequest
    {
        if ($request->mpesa_receipt === null && $outcome->status === StkStatus::Paid && $outcome->receipt !== null) {
            $request->forceFill(['mpesa_receipt' => $outcome->receipt])->save();
            ReconciliationIssue::resolve(ReconciliationIssueType::MissingReceipt, $request, 'receipt from a late callback');
        }

        return $request;
    }
}
