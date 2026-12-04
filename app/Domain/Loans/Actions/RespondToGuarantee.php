<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Loans\Enums\GuaranteeStatus;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\LoanEligibility;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanGuarantor;
use Illuminate\Support\Facades\DB;

/**
 * A named guarantor accepts or declines (SPEC §7). Accepting needs that much free savings; it is locked once the loan
 * is submitted, and freed when the loan is repaid, rejected or cancelled.
 */
final readonly class RespondToGuarantee
{
    public function __construct(private LoanEligibility $eligibility) {}

    /**
     * @throws InvalidLoan
     */
    public function handle(Loan $loan, Membership $guarantor, bool $accept): LoanGuarantor
    {
        return DB::transaction(function () use ($loan, $guarantor, $accept): LoanGuarantor {
            $locked = Loan::query()->lockForUpdate()->whereKey($loan->getKey())->firstOrFail();

            if ($locked->status !== LoanStatus::Draft) {
                throw InvalidLoan::wrongStatus(__('guaranteed'), __($locked->status->value));
            }

            $pledge = LoanGuarantor::query()
                ->where('loan_id', $locked->getKey())
                ->where('guarantor_id', $guarantor->getKey())
                ->first() ?? throw InvalidLoan::notAGuarantor();

            if ($pledge->status !== GuaranteeStatus::Pending) {
                throw InvalidLoan::alreadyAnswered();
            }

            if ($accept) {
                if ($guarantor->status !== MembershipStatus::Active) {
                    throw InvalidLoan::guarantorInactive($guarantor->member_no);
                }

                $free = $this->eligibility->freeSavings($guarantor, $locked);

                if ($free->lessThan($pledge->amount_minor)) {
                    throw InvalidLoan::guaranteeTooBig($free);
                }
            }

            $pledge->forceFill([
                'status' => $accept ? GuaranteeStatus::Accepted : GuaranteeStatus::Declined,
                'responded_at' => now(),
            ])->save();

            return $pledge;
        });
    }
}
