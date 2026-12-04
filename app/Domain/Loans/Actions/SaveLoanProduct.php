<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Shared\Money;

/**
 * Creates a loan product, or changes one (SPEC §7). Loans already applied for keep the terms they were given.
 */
final readonly class SaveLoanProduct
{
    public const int MAX_TERM_MONTHS = 60;

    public const int MAX_GRACE_DAYS = 60;

    public const int MAX_GUARANTORS = 5;

    /**
     * @param  array{name: string, interest_method: InterestMethod, rate_bp: int, term_months: int, savings_multiple_bp: int, fee_minor?: Money|null, fee_bp?: int|null, penalty_bp?: int, grace_days?: int, guarantors_required?: int, min_membership_months?: int, active?: bool}  $terms
     *
     * @throws InvalidLoan
     */
    public function handle(array $terms, ?LoanProduct $product = null): LoanProduct
    {
        $terms['name'] = trim($terms['name']);
        $this->check($terms);

        $product ??= new LoanProduct;
        $product->fill([
            'name' => $terms['name'],
            'interest_method' => $terms['interest_method'],
            'rate_bp' => $terms['rate_bp'],
            'term_months' => $terms['term_months'],
            'savings_multiple_bp' => $terms['savings_multiple_bp'],
            'fee_minor' => $terms['fee_minor'] ?? null,
            'fee_bp' => $terms['fee_bp'] ?? null,
            'penalty_bp' => $terms['penalty_bp'] ?? 0,
            'grace_days' => $terms['grace_days'] ?? 0,
            'guarantors_required' => $terms['guarantors_required'] ?? 0,
            'min_membership_months' => $terms['min_membership_months'] ?? 0,
            'active' => $terms['active'] ?? true,
        ])->save();

        return $product;
    }

    /**
     * @param  array<string, mixed>  $terms
     */
    private function check(array $terms): void
    {
        $fail = fn (string $why): InvalidLoan => InvalidLoan::product(__($why));

        if ($terms['name'] === '') {
            throw $fail('Give the product a name.');
        }

        if ($terms['term_months'] < 1 || $terms['term_months'] > self::MAX_TERM_MONTHS) {
            throw $fail('The term must be from 1 to 60 months.');
        }

        // 10% a month is far beyond any chama's rate; it catches a percentage typed as basis points.
        if ($terms['rate_bp'] < 0 || $terms['rate_bp'] > 1_000) {
            throw $fail('The interest rate must be from 0% to 10% a month.');
        }

        if ($terms['savings_multiple_bp'] < 1 || $terms['savings_multiple_bp'] > 100_000) {
            throw $fail('Members may borrow from just above 0× up to 10× their savings.');
        }

        $feeMinor = $terms['fee_minor'] ?? null;
        $feeBp = $terms['fee_bp'] ?? null;

        if ($feeMinor instanceof Money && $feeBp !== null) {
            throw $fail('Give the processing fee as an amount or a percentage, not both.');
        }

        if (($feeMinor instanceof Money && ! $feeMinor->isPositive()) || ($feeBp !== null && ($feeBp < 1 || $feeBp > 2_000))) {
            throw $fail('A processing fee must be more than zero, and at most 20% of the loan.');
        }

        if (($terms['penalty_bp'] ?? 0) < 0 || ($terms['penalty_bp'] ?? 0) > 5_000) {
            throw $fail('The late penalty must be from 0% to 50% of what is overdue.');
        }

        if (($terms['grace_days'] ?? 0) < 0 || ($terms['grace_days'] ?? 0) > self::MAX_GRACE_DAYS) {
            throw $fail('Grace days must be from 0 to 60.');
        }

        if (($terms['guarantors_required'] ?? 0) < 0 || ($terms['guarantors_required'] ?? 0) > self::MAX_GUARANTORS) {
            throw $fail('A product can ask for 0 to 5 guarantors.');
        }

        if (($terms['min_membership_months'] ?? 0) < 0 || ($terms['min_membership_months'] ?? 0) > 120) {
            throw $fail('The minimum membership must be from 0 to 120 months.');
        }
    }
}
