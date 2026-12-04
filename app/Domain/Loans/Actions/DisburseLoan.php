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
use App\Domain\Loans\Schedule\LoanScheduleCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pays out an approved loan (SPEC §4, §7) and starts its schedule.
 *
 * Two journal entries, as the posting table has them: the principal into Loans receivable (1100) for the borrower, out
 * of the paybill or the treasurer's cash; and the processing fee back in as Fees income (4200), since it is kept from
 * the payout. Installments fall due monthly from the disbursement date.
 */
final readonly class DisburseLoan
{
    public function __construct(
        private LedgerService $ledger,
        private LoanScheduleCalculator $calculator,
        private CurrentGroup $currentGroup,
    ) {}

    /**
     * @throws InvalidLoan
     */
    public function handle(Loan $loan, Membership $official, PaymentMethod $method, CarbonImmutable $disbursedOn): Loan
    {
        $today = CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();

        // Calendar dates: $disbursedOn may come in another timezone than the group's today.
        if ($disbursedOn->toDateString() > $today->toDateString()) {
            throw InvalidLoan::futureDate();
        }

        return DB::transaction(function () use ($loan, $official, $method, $disbursedOn): Loan {
            $locked = Loan::query()->with('member')->lockForUpdate()->whereKey($loan->getKey())->firstOrFail();

            if ($locked->status !== LoanStatus::Approved) {
                throw InvalidLoan::wrongStatus(__('disbursed'), __($locked->status->value));
            }

            $approvedOn = $locked->decided_at?->setTimezone($this->currentGroup->get()->timezone)->toDateString();

            if ($approvedOn !== null && $disbursedOn->toDateString() < $approvedOn) {
                throw InvalidLoan::product(__('A loan can\'t be paid out before the day it was approved.'));
            }

            $schedule = $this->calculator->calculate($locked->principal_minor, $locked->rate_bp, $locked->term_months, $locked->interest_method);

            foreach ($schedule->rows as $row) {
                $locked->installments()->create([
                    'number' => $row->number,
                    'due_on' => $disbursedOn->addMonthsNoOverflow($row->number)->toDateString(),
                    'principal_minor' => $row->principal,
                    'interest_minor' => $row->interest,
                ]);
            }

            $borrower = $locked->member;
            $account = $method->receivingAccount();

            $disbursement = $this->ledger->post(new EntryData(
                type: EntryType::LoanDisbursed,
                description: "Loan to member {$borrower->member_no}",
                lines: [
                    LineData::debit(AccountCode::LoansReceivable, $locked->principal_minor, $borrower),
                    LineData::credit($account, $locked->principal_minor),
                ],
                effectiveDate: $disbursedOn,
                idempotencyKey: "loan-disbursement:{$locked->getKey()}",
                source: $locked,
                createdBy: $official->user_id,
            ));

            $fee = null;

            if ($locked->fee_minor->isPositive()) {
                $fee = $this->ledger->post(new EntryData(
                    type: EntryType::ProcessingFee,
                    description: "Processing fee on the loan to member {$borrower->member_no}",
                    lines: [
                        LineData::debit($account, $locked->fee_minor),
                        LineData::credit(AccountCode::FeesIncome, $locked->fee_minor),
                    ],
                    effectiveDate: $disbursedOn,
                    idempotencyKey: "loan-fee:{$locked->getKey()}",
                    source: $locked,
                    createdBy: $official->user_id,
                ));
            }

            $locked->forceFill([
                'status' => LoanStatus::Active,
                'disbursed_on' => $disbursedOn->toDateString(),
                'disbursement_method' => $method,
                'disbursement_entry_id' => $disbursement->getKey(),
                'fee_entry_id' => $fee?->getKey(),
            ])->save();

            return $locked->load('installments');
        });
    }
}
