<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Payments\Enums\C2bReceiptStatus;
use App\Domain\Payments\Enums\C2bUnmatchedReason;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Gateway\C2bPayment;
use App\Domain\Payments\MemberAccounts;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Payments\Models\ReconciliationIssue;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Books a paybill or till payment in the current group (SPEC §10, ADR 0010).
 *
 * - The account number names a member who can contribute, and the group has exactly one open schedule: it is that
 *   member's M-Pesa contribution at once (Dr 1000, Cr the schedule's account).
 * - Anything else is received but unallocated (Dr 1000, Cr 2900), with a reconciliation issue for officials.
 *
 * M-Pesa's TransID is unique, so a repeated confirmation returns the first receipt and counts nothing twice.
 */
final readonly class RecordC2bReceipt
{
    public function __construct(
        private RecordContribution $recordContribution,
        private LedgerService $ledger,
        private MemberAccounts $accounts,
        private CurrentGroup $currentGroup,
    ) {}

    public function handle(C2bPayment $payment): MpesaC2bReceipt
    {
        $existing = MpesaC2bReceipt::query()->where('trans_id', $payment->transId)->first();

        if ($existing instanceof MpesaC2bReceipt) {
            return $existing;
        }

        try {
            return DB::transaction(fn (): MpesaC2bReceipt => $this->record($payment));
        } catch (UniqueConstraintViolationException $e) {
            // The same confirmation, processed twice at once; the other one won.
            return MpesaC2bReceipt::query()->where('trans_id', $payment->transId)->first() ?? throw $e;
        }
    }

    private function record(C2bPayment $payment): MpesaC2bReceipt
    {
        $receivedOn = $payment->paidAt->setTimezone($this->currentGroup->get()->timezone)->startOfDay();

        $receipt = MpesaC2bReceipt::query()->create([
            'trans_id' => $payment->transId,
            'trans_type' => $payment->transactionType,
            'shortcode' => $payment->shortcode,
            'bill_ref' => $payment->billRef,
            'amount_minor' => $payment->amount,
            // Eloquent writes a date's wall-clock time as it is, so convert from Nairobi to the app's zone first.
            'paid_at' => $payment->paidAt->setTimezone(config()->string('app.timezone')),
            'msisdn_masked' => $payment->msisdnMasked,
            'payer_first_name' => $payment->firstName,
            'status' => C2bReceiptStatus::Unallocated,
        ]);

        [$member, $schedule, $reason] = $this->match($payment);

        if ($member instanceof Membership && $schedule instanceof ContributionSchedule) {
            try {
                $contribution = $this->recordContribution->handle(
                    $member,
                    $schedule,
                    $payment->amount,
                    PaymentMethod::Mpesa,
                    $receivedOn,
                    idempotencyKey: "mpesa-c2b:{$payment->transId}",
                );

                $receipt->forceFill([
                    'status' => C2bReceiptStatus::Matched,
                    'member_id' => $member->getKey(),
                    'schedule_id' => $schedule->getKey(),
                    'contribution_id' => $contribution->getKey(),
                    'journal_entry_id' => $contribution->journal_entry_id,
                ])->save();

                return $receipt;
            } catch (InvalidContribution) {
                $reason = C2bUnmatchedReason::MemberCannotContribute;
            }
        }

        return $this->holdInSuspense($receipt, $payment, $receivedOn, $member, $reason ?? C2bUnmatchedReason::UnknownAccount);
    }

    /**
     * @return array{0: Membership|null, 1: ContributionSchedule|null, 2: C2bUnmatchedReason|null}
     */
    private function match(C2bPayment $payment): array
    {
        if ($payment->billRef === null) {
            return [null, null, C2bUnmatchedReason::NoAccountNumber];
        }

        $member = $this->accounts->find($payment->billRef);

        if (! $member instanceof Membership) {
            return [null, null, C2bUnmatchedReason::UnknownAccount];
        }

        $schedules = ContributionSchedule::query()->where('active', true)->limit(2)->get();

        return $schedules->count() === 1
            ? [$member, $schedules->first(), null]
            : [$member, null, C2bUnmatchedReason::ScheduleUnclear];
    }

    private function holdInSuspense(
        MpesaC2bReceipt $receipt,
        C2bPayment $payment,
        CarbonImmutable $receivedOn,
        ?Membership $member,
        C2bUnmatchedReason $reason,
    ): MpesaC2bReceipt {
        $entry = $this->ledger->post(new EntryData(
            type: EntryType::UnmatchedReceipt,
            description: "M-Pesa payment {$payment->transId}, waiting to be allocated",
            lines: [
                LineData::debit(AccountCode::MpesaPaybill, $payment->amount),
                LineData::credit(AccountCode::UnallocatedReceipts, $payment->amount),
            ],
            effectiveDate: $receivedOn,
            idempotencyKey: "mpesa-c2b:{$payment->transId}",
            source: $receipt,
        ));

        $receipt->forceFill([
            'unmatched_reason' => $reason,
            'member_id' => $member?->getKey(),
            'journal_entry_id' => $entry->getKey(),
        ])->save();

        ReconciliationIssue::raise(ReconciliationIssueType::UnallocatedReceipt, $receipt);

        return $receipt;
    }
}
