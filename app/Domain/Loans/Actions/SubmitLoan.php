<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\LoanEligibility;
use App\Domain\Loans\Models\Loan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sends a draft for a decision once every guarantor has answered and the borrower qualifies (SPEC §7). From here the
 * accepted pledges lock the guarantors' savings.
 */
final readonly class SubmitLoan
{
    public function __construct(private LoanEligibility $eligibility, private CurrentGroup $currentGroup) {}

    /**
     * @throws InvalidLoan
     */
    public function handle(Loan $loan): Loan
    {
        return DB::transaction(function () use ($loan): Loan {
            $locked = Loan::query()->lockForUpdate()->whereKey($loan->getKey())->firstOrFail();

            if ($locked->status !== LoanStatus::Draft) {
                throw InvalidLoan::wrongStatus(__('submitted'), __($locked->status->value));
            }

            $problems = $this->eligibility->problems($locked, CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay());

            if ($problems !== []) {
                throw InvalidLoan::notEligible($problems);
            }

            $locked->forceFill(['status' => LoanStatus::Submitted, 'submitted_at' => now()])->save();

            return $locked;
        });
    }
}
