<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Loans\Enums\GuaranteeStatus;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Shared\Money;
use Illuminate\Support\Facades\DB;

/**
 * Starts a loan application as a draft (SPEC §7) and asks the named guarantors. The product's terms are copied onto
 * the loan here, so later changes to the product don't touch it. Eligibility is checked when it is submitted.
 */
final readonly class ApplyForLoan
{
    /**
     * @param  list<array{member: Membership, amount: Money}>  $guarantors
     *
     * @throws InvalidLoan
     */
    public function handle(
        LoanProduct $product,
        Membership $borrower,
        Money $principal,
        array $guarantors,
        ?string $purpose,
        Membership $appliedBy,
    ): Loan {
        $this->check($product, $borrower, $principal, $guarantors);
        $purpose = $purpose === null ? null : trim($purpose);

        return DB::transaction(function () use ($product, $borrower, $principal, $guarantors, $purpose, $appliedBy): Loan {
            $loan = Loan::query()->create([
                'product_id' => $product->getKey(),
                'member_id' => $borrower->getKey(),
                'principal_minor' => $principal,
                'interest_method' => $product->interest_method,
                'rate_bp' => $product->rate_bp,
                'term_months' => $product->term_months,
                'fee_minor' => $product->feeFor($principal),
                'penalty_bp' => $product->penalty_bp,
                'grace_days' => $product->grace_days,
                'purpose' => $purpose === '' ? null : $purpose,
                'status' => LoanStatus::Draft,
                'applied_by' => $appliedBy->getKey(),
            ]);

            foreach ($guarantors as $pledge) {
                $loan->guarantors()->create([
                    'guarantor_id' => $pledge['member']->getKey(),
                    'amount_minor' => $pledge['amount'],
                    'status' => GuaranteeStatus::Pending,
                ]);
            }

            return $loan->load('guarantors');
        });
    }

    /**
     * @param  list<array{member: Membership, amount: Money}>  $guarantors
     */
    private function check(LoanProduct $product, Membership $borrower, Money $principal, array $guarantors): void
    {
        if (! $product->active) {
            throw InvalidLoan::productInactive();
        }

        if (! $principal->isPositive()) {
            throw InvalidLoan::notPositive();
        }

        if (! $product->feeFor($principal)->lessThan($principal)) {
            throw InvalidLoan::feeTooHigh();
        }

        $seen = [];

        foreach ($guarantors as $pledge) {
            $member = $pledge['member'];

            if ($member->is($borrower)) {
                throw InvalidLoan::ownGuarantee();
            }

            if (isset($seen[$member->getKey()])) {
                throw InvalidLoan::guarantorTwice();
            }

            if ($member->status !== MembershipStatus::Active) {
                throw InvalidLoan::guarantorInactive($member->member_no);
            }

            if (! $pledge['amount']->isPositive()) {
                throw InvalidLoan::product(__('Each guarantor must pledge more than zero.'));
            }

            $seen[$member->getKey()] = true;
        }
    }
}
