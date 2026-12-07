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
 * The first official asks to write off a defaulted loan (SPEC §7, ADR 0009), saying whether the guarantors' pledges are
 * taken from their savings first. A second official, also not the borrower, decides.
 */
final readonly class RequestLoanWriteOff
{
    public function __construct(private TwoOfficials $twoOfficials) {}

    /**
     * @throws InvalidLoan
     * @throws ApprovalRefused
     */
    public function handle(Loan $loan, Membership $maker, string $reason, bool $fromGuarantors): Approval
    {
        return DB::transaction(function () use ($loan, $maker, $reason, $fromGuarantors): Approval {
            $locked = Loan::query()->lockForUpdate()->whereKey($loan->getKey())->firstOrFail();

            if ($locked->status !== LoanStatus::Defaulted) {
                throw InvalidLoan::wrongStatus(__('written off'), __($locked->status->value));
            }

            if ($locked->member_id === $maker->getKey()) {
                throw InvalidLoan::borrowerDecides();
            }

            return $this->twoOfficials->request($locked, ApprovalAction::LoanWriteOff, $maker, $reason, [
                'from_guarantors' => $fromGuarantors ? 'yes' : 'no',
            ]);
        });
    }
}
