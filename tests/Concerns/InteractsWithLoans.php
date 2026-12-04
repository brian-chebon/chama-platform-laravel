<?php

namespace Tests\Concerns;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Loans\Actions\ApplyForLoan;
use App\Domain\Loans\Actions\DecideLoanApproval;
use App\Domain\Loans\Actions\DisburseLoan;
use App\Domain\Loans\Actions\RequestLoanApproval;
use App\Domain\Loans\Actions\RespondToGuarantee;
use App\Domain\Loans\Actions\SaveLoanProduct;
use App\Domain\Loans\Actions\SubmitLoan;
use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * Builds loans through the real actions, for tests that start further along the lifecycle. Use with
 * InteractsWithGroups.
 */
trait InteractsWithLoans
{
    /**
     * Flat 1% a month over 3 months, up to 3× free savings, a 1% fee, a 10% late penalty after 5 days' grace, one
     * guarantor, three months' membership.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function loanProduct(array $overrides = []): LoanProduct
    {
        /** @var array{name: string, interest_method: InterestMethod, rate_bp: int, term_months: int, savings_multiple_bp: int} $terms */
        $terms = [
            'name' => 'Development',
            'interest_method' => InterestMethod::Flat,
            'rate_bp' => 100,
            'term_months' => 3,
            'savings_multiple_bp' => 30_000,
            'fee_bp' => 100,
            'penalty_bp' => 1_000,
            'grace_days' => 5,
            'guarantors_required' => 1,
            'min_membership_months' => 3,
            ...$overrides,
        ];

        return resolve(SaveLoanProduct::class)->handle($terms);
    }

    protected function saveFor(Membership $member, int $minor): void
    {
        resolve(LedgerService::class)->post($this->cashContribution($member, $minor));
    }

    /**
     * @param  list<array{Membership, int}>  $guarantors
     */
    protected function draftLoan(LoanProduct $product, Membership $borrower, int $minor, array $guarantors = [], ?Membership $appliedBy = null): Loan
    {
        return resolve(ApplyForLoan::class)->handle(
            $product,
            $borrower,
            Money::ofMinor($minor),
            array_map(fn (array $g): array => ['member' => $g[0], 'amount' => Money::ofMinor($g[1])], $guarantors),
            'Dairy cow',
            $appliedBy ?? $borrower,
        );
    }

    /**
     * A draft whose guarantors have all accepted, then submitted.
     *
     * @param  list<array{Membership, int}>  $guarantors
     */
    protected function submittedLoan(LoanProduct $product, Membership $borrower, int $minor, array $guarantors = []): Loan
    {
        $loan = $this->draftLoan($product, $borrower, $minor, $guarantors);

        foreach ($guarantors as [$guarantor]) {
            resolve(RespondToGuarantee::class)->handle($loan, $guarantor, true);
        }

        return resolve(SubmitLoan::class)->handle($loan);
    }

    /**
     * @param  list<array{Membership, int}>  $guarantors
     */
    protected function approvedLoan(LoanProduct $product, Membership $borrower, int $minor, array $guarantors, Membership $maker, Membership $checker): Loan
    {
        $loan = $this->submittedLoan($product, $borrower, $minor, $guarantors);
        $approval = resolve(RequestLoanApproval::class)->handle($loan, $maker, 'Steady saver, purpose checked');
        resolve(DecideLoanApproval::class)->handle($approval, $checker, true);

        return $loan->refresh();
    }

    /**
     * @param  list<array{Membership, int}>  $guarantors
     */
    protected function activeLoan(LoanProduct $product, Membership $borrower, int $minor, array $guarantors, Membership $maker, Membership $checker, Membership $treasurer, string $disbursedOn): Loan
    {
        $loan = $this->approvedLoan($product, $borrower, $minor, $guarantors, $maker, $checker);

        return resolve(DisburseLoan::class)->handle($loan, $treasurer, PaymentMethod::Cash, CarbonImmutable::parse($disbursedOn));
    }

    /**
     * Every entry balances, the trial balance is zero and the balances projection matches the lines (ADR 0004).
     */
    protected function expectSoundLedger(): void
    {
        $verifier = resolve(LedgerVerifier::class);

        expect($verifier->unbalancedEntries())->toBeEmpty()
            ->and($verifier->trialBalanceMinor())->toBe(0)
            ->and($verifier->drift())->toBeEmpty();
    }
}
