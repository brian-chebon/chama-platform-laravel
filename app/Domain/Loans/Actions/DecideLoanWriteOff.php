<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Loans\Enums\GuaranteeStatus;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanGuarantor;
use App\Domain\Notifications\Messages\GuaranteeCalled;
use App\Domain\Notifications\Notifier;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The second official approves or rejects writing off a defaulted loan (SPEC §7, ADR 0009).
 *
 * On approval, with the day's figures rather than the request's (the borrower may have paid since):
 * - if asked, each guarantor who accepted pays up to their pledge from their savings, in the order they were named,
 *   until the principal is covered: Dr Member savings (2000, the guarantor), Cr Loans receivable (1100, the borrower);
 * - whatever principal is left is a loss: Dr Loan losses (5200), Cr Loans receivable (1100, the borrower).
 * Unpaid interest and penalties were never income (ADR 0004), so nothing is reversed. The loan is closed as written
 * off, which frees the guarantors' pledges.
 */
final readonly class DecideLoanWriteOff
{
    public function __construct(
        private TwoOfficials $twoOfficials,
        private LedgerService $ledger,
        private CurrentGroup $currentGroup,
        private Notifier $notifier,
    ) {}

    /**
     * @throws InvalidLoan
     * @throws ApprovalRefused
     */
    public function handle(Approval $approval, Membership $checker, bool $approve, ?string $note = null, ?CarbonImmutable $today = null): Approval
    {
        if ($approval->action !== ApprovalAction::LoanWriteOff) {
            throw new InvalidArgumentException("Approval {$approval->getKey()} isn't a loan write-off.");
        }

        $today ??= CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();

        return DB::transaction(function () use ($approval, $checker, $approve, $note, $today): Approval {
            $loan = Loan::query()->with(['installments', 'member', 'guarantors.guarantor'])->lockForUpdate()->whereKey($approval->subject_id)->firstOrFail();

            if ($loan->member_id === $checker->getKey()) {
                throw InvalidLoan::borrowerDecides();
            }

            return $this->twoOfficials->decide($approval, $checker, $approve, $note, function (Approval $approved) use ($loan, $checker, $today): void {
                if ($loan->status !== LoanStatus::Defaulted) {
                    throw InvalidLoan::wrongStatus(__('written off'), __($loan->status->value));
                }

                $this->writeOff($loan, $checker, $today, ($approved->details['from_guarantors'] ?? 'no') === 'yes');
            });
        });
    }

    private function writeOff(Loan $loan, Membership $checker, CarbonImmutable $today, bool $fromGuarantors): void
    {
        $borrower = $loan->member;
        $owed = $loan->principalOutstanding();
        $recovered = Money::zero();
        $lines = [];
        /** @var list<array{LoanGuarantor, Money}> $taken */
        $taken = [];

        if ($fromGuarantors) {
            $pledges = $loan->guarantors
                ->where('status', GuaranteeStatus::Accepted)
                ->sortBy(fn (LoanGuarantor $g): string => $g->created_at?->toIso8601String().$g->id);

            foreach ($pledges as $pledge) {
                $left = $owed->minus($recovered);

                if (! $left->isPositive()) {
                    break;
                }

                $savings = $this->ledger->balance(AccountCode::MemberSavings, $pledge->guarantor);
                $take = Money::min(Money::min($pledge->amount_minor, $savings), $left);

                if ($take->isPositive()) {
                    $lines[] = LineData::debit(AccountCode::MemberSavings, $take, $pledge->guarantor);
                    $recovered = $recovered->plus($take);
                    $taken[] = [$pledge, $take];
                }
            }
        }

        if ($recovered->isPositive()) {
            $lines[] = LineData::credit(AccountCode::LoansReceivable, $recovered, $borrower);
            $this->ledger->post(new EntryData(
                type: EntryType::GuarantorRecovery,
                description: "Guarantors cover the loan to member {$borrower->member_no}",
                lines: $lines,
                effectiveDate: $today,
                idempotencyKey: "loan-guarantors:{$loan->getKey()}",
                source: $loan,
                createdBy: $checker->user_id,
            ));
        }

        $lost = $owed->minus($recovered);

        if ($lost->isPositive()) {
            $this->ledger->post(new EntryData(
                type: EntryType::LoanWrittenOff,
                description: "Loan to member {$borrower->member_no} written off",
                lines: [
                    LineData::debit(AccountCode::LoanLosses, $lost),
                    LineData::credit(AccountCode::LoansReceivable, $lost, $borrower),
                ],
                effectiveDate: $today,
                idempotencyKey: "loan-write-off:{$loan->getKey()}",
                source: $loan,
                createdBy: $checker->user_id,
            ));
        }

        $loan->forceFill([
            'status' => LoanStatus::WrittenOff,
            'written_off_on' => $today->toDateString(),
            'recovered_minor' => $recovered,
            'written_off_minor' => $lost,
        ])->save();

        $group = $this->currentGroup->get();

        foreach ($taken as [$pledge, $take]) {
            $this->notifier->send($pledge->guarantor->user, new GuaranteeCalled($group->id, $group->name, $borrower->user->name, $take->format(), taken: true));
        }
    }
}
