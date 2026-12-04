<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Groups\Models\Membership;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\Loan;
use Illuminate\Support\Facades\DB;

/**
 * The first official recommends a submitted loan (the maker, ADR 0009); a second official then approves or rejects it.
 * The borrower never takes part in deciding their own loan, even when they are an official.
 */
final readonly class RequestLoanApproval
{
    public function __construct(private TwoOfficials $twoOfficials) {}

    /**
     * @throws InvalidLoan
     * @throws ApprovalRefused
     */
    public function handle(Loan $loan, Membership $maker, string $reason): Approval
    {
        return DB::transaction(function () use ($loan, $maker, $reason): Approval {
            $locked = Loan::query()->lockForUpdate()->whereKey($loan->getKey())->firstOrFail();

            if ($locked->status !== LoanStatus::Submitted) {
                throw InvalidLoan::wrongStatus(__('sent for approval'), __($locked->status->value));
            }

            if ($locked->member_id === $maker->getKey()) {
                throw InvalidLoan::borrowerDecides();
            }

            return $this->twoOfficials->request($locked, ApprovalAction::LoanApproval, $maker, $reason);
        });
    }
}
