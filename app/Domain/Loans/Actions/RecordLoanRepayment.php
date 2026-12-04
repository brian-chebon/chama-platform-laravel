<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanInstallment;
use App\Domain\Loans\Models\LoanRepayment;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Records a payment towards a loan and splits it (SPEC §7).
 *
 * The split: first what has fallen due by the payment date (installments due on or before it), as penalties, then
 * interest, then principal, each oldest installment first; then anything left pays the installments not yet due,
 * oldest first, interest before principal. A payment can't be more than the loan still owes.
 *
 * In the ledger (SPEC §4): the money comes into the paybill or the treasurer's cash (or out of Unallocated receipts,
 * 2900, for an M-Pesa receipt that was held there first); the penalty part is Fines income (4100), the interest part
 * Interest income (4000), and the principal part reduces the borrower's Loans receivable (1100).
 */
final readonly class RecordLoanRepayment
{
    public function __construct(private LedgerService $ledger, private CurrentGroup $currentGroup) {}

    /**
     * @throws InvalidLoan
     */
    public function handle(
        Loan $loan,
        Money $amount,
        PaymentMethod $method,
        CarbonImmutable $receivedOn,
        ?Membership $recordedBy = null,
        bool $fromSuspense = false,
    ): LoanRepayment {
        if (! $amount->isPositive()) {
            throw InvalidLoan::product(__('A repayment must be more than zero.'));
        }

        if ($fromSuspense && $method !== PaymentMethod::Mpesa) {
            throw InvalidLoan::suspenseNeedsMpesa();
        }

        $today = CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();

        // Calendar dates throughout: $receivedOn may come in another timezone than the group's today.
        if ($receivedOn->toDateString() > $today->toDateString()) {
            throw InvalidLoan::futureDate();
        }

        return DB::transaction(function () use ($loan, $amount, $method, $receivedOn, $recordedBy, $fromSuspense): LoanRepayment {
            $locked = Loan::query()->with('member')->lockForUpdate()->whereKey($loan->getKey())->firstOrFail();

            if (! $locked->isStatus(LoanStatus::Active, LoanStatus::Defaulted)) {
                throw InvalidLoan::wrongStatus(__('repaid'), __($locked->status->value));
            }

            if ($locked->disbursed_on !== null && $receivedOn->toDateString() < $locked->disbursed_on->toDateString()) {
                throw InvalidLoan::product(__('A repayment can\'t be dated before the loan was paid out.'));
            }

            /** @var Collection<int, LoanInstallment> $installments */
            $installments = $locked->installments()->lockForUpdate()->get();
            $owed = $installments->reduce(fn (Money $sum, LoanInstallment $i): Money => $sum->plus($i->owed()), Money::zero());

            if ($amount->greaterThan($owed)) {
                throw InvalidLoan::overpaid($owed);
            }

            [$penalty, $interest, $principal] = $this->allocate($installments, $amount, $receivedOn);

            foreach ($installments as $installment) {
                if ($installment->isPaid() && $installment->paid_on === null) {
                    $installment->forceFill(['paid_on' => $receivedOn->toDateString()]);
                }

                $installment->save();
            }

            $repayment = LoanRepayment::query()->create([
                'loan_id' => $locked->getKey(),
                'member_id' => $locked->member_id,
                'amount_minor' => $amount,
                'penalty_minor' => $penalty,
                'interest_minor' => $interest,
                'principal_minor' => $principal,
                'method' => $method,
                'received_on' => $receivedOn->toDateString(),
                'from_suspense' => $fromSuspense,
                'recorded_by' => $recordedBy?->getKey(),
            ]);

            $borrower = $locked->member;
            $lines = [LineData::debit($fromSuspense ? AccountCode::UnallocatedReceipts : $method->receivingAccount(), $amount)];

            if ($penalty->isPositive()) {
                $lines[] = LineData::credit(AccountCode::FinesIncome, $penalty, memo: 'loan penalty');
            }

            if ($interest->isPositive()) {
                $lines[] = LineData::credit(AccountCode::InterestIncome, $interest);
            }

            if ($principal->isPositive()) {
                $lines[] = LineData::credit(AccountCode::LoansReceivable, $principal, $borrower);
            }

            $entry = $this->ledger->post(new EntryData(
                type: $fromSuspense ? EntryType::ReceiptAllocated : EntryType::LoanRepayment,
                description: "Loan repayment by member {$borrower->member_no}",
                lines: $lines,
                effectiveDate: $receivedOn,
                idempotencyKey: "loan-repayment:{$repayment->getKey()}",
                source: $repayment,
                createdBy: $recordedBy?->user_id,
            ));

            $repayment->forceFill(['journal_entry_id' => $entry->getKey()])->save();

            if ($installments->every(fn (LoanInstallment $i): bool => $i->isPaid())) {
                $locked->forceFill(['status' => LoanStatus::Repaid, 'repaid_at' => now()])->save();
            }

            return $repayment;
        });
    }

    /**
     * Applies $amount to the installments in place and returns the [penalty, interest, principal] parts.
     *
     * @param  Collection<int, LoanInstallment>  $installments  ordered by number
     * @return array{Money, Money, Money}
     */
    private function allocate(Collection $installments, Money $amount, CarbonImmutable $receivedOn): array
    {
        $left = $amount;
        $parts = ['penalty' => Money::zero(), 'interest' => Money::zero(), 'principal' => Money::zero()];

        $take = function (LoanInstallment $installment, string $part) use (&$left, &$parts): void {
            $due = $installment->{"{$part}_minor"}->minus($installment->{"{$part}_paid_minor"});
            $paid = Money::min($due, $left);

            if ($paid->isPositive()) {
                $installment->{"{$part}_paid_minor"} = $installment->{"{$part}_paid_minor"}->plus($paid);
                $parts[$part] = $parts[$part]->plus($paid);
                $left = $left->minus($paid);
            }
        };

        $due = $installments->filter(fn (LoanInstallment $i): bool => $i->due_on->toDateString() <= $receivedOn->toDateString());
        $notYetDue = $installments->diffKeys($due);

        foreach (['penalty', 'interest', 'principal'] as $part) {
            foreach ($due as $installment) {
                $take($installment, $part);
            }
        }

        foreach ($notYetDue as $installment) {
            foreach (['penalty', 'interest', 'principal'] as $part) {
                $take($installment, $part);
            }
        }

        return [$parts['penalty'], $parts['interest'], $parts['principal']];
    }
}
