<?php

declare(strict_types=1);

namespace App\Domain\Loans;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Loans\Enums\GuaranteeStatus;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanGuarantor;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Loans\Schedule\LoanScheduleCalculator;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * The borrowing rules of SPEC §7, in one place for the application form, submission and the approval.
 *
 * - Savings are the member's balance in Member savings (2000). Pledges they have accepted on others' open loans lock
 *   that much of it, and what is left is their free savings.
 * - A member may owe, across all their open loans, up to the product's multiple of their free savings. A loan still
 *   being decided counts at its full principal; a disbursed one at the principal it still owes.
 */
final readonly class LoanEligibility
{
    public function __construct(private LedgerService $ledger, private LoanScheduleCalculator $calculator) {}

    public function savings(Membership $member): Money
    {
        return $this->ledger->balance(AccountCode::MemberSavings, $member);
    }

    /**
     * What $member has pledged on others' loans that are still open, leaving out $except.
     */
    public function locked(Membership $member, ?Loan $except = null): Money
    {
        $minor = LoanGuarantor::query()
            ->where('guarantor_id', $member->getKey())
            ->where('status', GuaranteeStatus::Accepted)
            ->whereHas('loan', fn ($q) => $q->whereIn('status', LoanStatus::holdingGuarantees()))
            ->when($except instanceof Loan, fn ($q) => $q->where('loan_id', '!=', $except?->getKey()))
            ->sum('amount_minor');

        return Money::ofMinor((int) $minor);
    }

    public function freeSavings(Membership $member, ?Loan $except = null): Money
    {
        return $this->savings($member)->minus($this->locked($member, $except));
    }

    /**
     * Principal $member owes, or is about to owe, on their open loans other than $except.
     */
    public function owedOnOpenLoans(Membership $member, ?Loan $except = null): Money
    {
        return Loan::query()
            ->with('installments')
            ->where('member_id', $member->getKey())
            ->whereIn('status', LoanStatus::open())
            ->when($except instanceof Loan, fn ($q) => $q->whereKeyNot($except?->getKey()))
            ->get()
            ->reduce(
                fn (Money $sum, Loan $loan): Money => $sum->plus(
                    $loan->isStatus(LoanStatus::Submitted, LoanStatus::Approved) ? $loan->principal_minor : $loan->principalOutstanding(),
                ),
                Money::zero(),
            );
    }

    /**
     * A preview of a loan before it is applied for: the schedule, the fee, the limit and anything in the way. Guarantors
     * aren't looked at here; they are named on the application.
     */
    public function quote(LoanProduct $product, Membership $borrower, Money $principal, CarbonImmutable $today): LoanQuote
    {
        $free = $this->freeSavings($borrower);
        $owed = $this->owedOnOpenLoans($borrower);
        $limit = $product->limitFor($free);
        $fee = $product->feeFor($principal);

        $problems = $this->borrowerProblems($product, $borrower, $today);

        if ($principal->plus($owed)->greaterThan($limit)) {
            $room = $limit->minus($owed);
            $problems[] = __('The most you can borrow now is :amount (:multiple× your free savings of :free, less what you owe on other loans).', [
                'amount' => ($room->isNegative() ? Money::zero() : $room)->format(),
                'multiple' => rtrim(rtrim(number_format($product->savings_multiple_bp / 10_000, 2), '0'), '.'),
                'free' => $free->format(),
            ]);
        }

        if (! $fee->lessThan($principal)) {
            $problems[] = __('The processing fee would take the whole loan.');
        }

        return new LoanQuote(
            schedule: $this->calculator->calculate($principal, $product->rate_bp, $product->term_months, $product->interest_method),
            fee: $fee,
            freeSavings: $free,
            owedOnOtherLoans: $owed,
            limit: $limit,
            problems: $problems,
        );
    }

    /**
     * Everything that stops $loan going ahead today, in words for the person; empty when it can. Used on submission and
     * again when the second official approves, since savings and pledges can change in between.
     *
     * @return list<string>
     */
    public function problems(Loan $loan, CarbonImmutable $today): array
    {
        $loan->loadMissing(['product', 'member.user', 'guarantors.guarantor']);
        $product = $loan->product;
        $borrower = $loan->member;

        $problems = $this->borrowerProblems($product, $borrower, $today);

        $owed = $this->owedOnOpenLoans($borrower, $loan);
        $limit = $product->limitFor($this->freeSavings($borrower));

        if ($loan->principal_minor->plus($owed)->greaterThan($limit)) {
            $problems[] = __('The loan and the :owed owed on other loans come to more than the limit of :limit.', [
                'owed' => $owed->format(),
                'limit' => $limit->format(),
            ]);
        }

        if ($loan->guarantors->contains(fn (LoanGuarantor $g): bool => $g->status === GuaranteeStatus::Pending)) {
            $problems[] = __('Every guarantor has to answer first.');
        }

        $accepted = $loan->guarantors->where('status', GuaranteeStatus::Accepted);

        if ($accepted->count() < $product->guarantors_required) {
            $problems[] = trans_choice('This loan needs :count guarantor.|This loan needs :count guarantors.', $product->guarantors_required);
        }

        foreach ($accepted as $pledge) {
            $guarantor = $pledge->guarantor;

            if ($guarantor->status !== MembershipStatus::Active) {
                $problems[] = __('Guarantor :no is no longer an active member.', ['no' => $guarantor->member_no]);
            } elseif ($this->freeSavings($guarantor, $loan)->lessThan($pledge->amount_minor)) {
                $problems[] = __('Guarantor :no no longer has :amount of free savings.', ['no' => $guarantor->member_no, 'amount' => $pledge->amount_minor->format()]);
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function borrowerProblems(LoanProduct $product, Membership $borrower, CarbonImmutable $today): array
    {
        $problems = [];

        if (! $product->active) {
            $problems[] = __('This loan product is no longer offered.');
        }

        if ($borrower->status !== MembershipStatus::Active) {
            $problems[] = __('Only an active member can borrow.');
        }

        $joined = $borrower->joined_at === null ? null : CarbonImmutable::parse($borrower->joined_at);

        // Calendar dates only: joined_at comes back in UTC, $today is the group's.
        if ($product->min_membership_months > 0 && (! $joined instanceof CarbonImmutable || $joined->addMonthsNoOverflow($product->min_membership_months)->toDateString() > $today->toDateString())) {
            $problems[] = trans_choice('This loan is for members of at least :count month.|This loan is for members of at least :count months.', $product->min_membership_months);
        }

        $defaulted = Loan::query()
            ->where('member_id', $borrower->getKey())
            ->whereIn('status', [LoanStatus::Defaulted, LoanStatus::WrittenOff])
            ->exists();

        if ($defaulted) {
            $problems[] = __('A member with a defaulted loan can\'t borrow again.');
        }

        return $problems;
    }
}
