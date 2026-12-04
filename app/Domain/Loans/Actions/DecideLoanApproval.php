<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\LoanEligibility;
use App\Domain\Loans\Models\Loan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The second official approves or rejects a recommended loan (SPEC §7, ADR 0009). The rules are checked again on
 * approval, because savings and pledges may have changed since it was submitted. Rejecting closes the loan.
 */
final readonly class DecideLoanApproval
{
    public function __construct(
        private TwoOfficials $twoOfficials,
        private LoanEligibility $eligibility,
        private CurrentGroup $currentGroup,
    ) {}

    /**
     * @throws InvalidLoan
     * @throws ApprovalRefused
     */
    public function handle(Approval $approval, Membership $checker, bool $approve, ?string $note = null): Approval
    {
        if ($approval->action !== ApprovalAction::LoanApproval) {
            throw new InvalidArgumentException("Approval {$approval->getKey()} isn't a loan approval.");
        }

        return DB::transaction(function () use ($approval, $checker, $approve, $note): Approval {
            $loan = Loan::query()->lockForUpdate()->whereKey($approval->subject_id)->firstOrFail();

            if ($loan->member_id === $checker->getKey()) {
                throw InvalidLoan::borrowerDecides();
            }

            $decided = $this->twoOfficials->decide($approval, $checker, $approve, $note, function () use ($loan): void {
                if ($loan->status !== LoanStatus::Submitted) {
                    throw InvalidLoan::wrongStatus(__('approved'), __($loan->status->value));
                }

                $problems = $this->eligibility->problems($loan, CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay());

                if ($problems !== []) {
                    throw InvalidLoan::notEligible($problems);
                }

                $loan->forceFill(['status' => LoanStatus::Approved, 'decided_at' => now()])->save();
            });

            if ($decided->status === ApprovalStatus::Rejected && $loan->status === LoanStatus::Submitted) {
                $loan->forceFill(['status' => LoanStatus::Rejected, 'decided_at' => now()])->save();
            }

            return $decided;
        });
    }
}
