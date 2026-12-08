<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Enums\GuaranteeStatus;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanGuarantor;
use App\Domain\Notifications\Messages\GuaranteeCalled;
use App\Domain\Notifications\Notifier;
use App\Domain\Shared\Money;
use Illuminate\Support\Facades\DB;

/**
 * The first official asks to write off a defaulted loan (SPEC §7, ADR 0009), saying whether the guarantors' pledges are
 * taken from their savings first. A second official, also not the borrower, decides. When the guarantors would pay,
 * each one who accepted is told now, with the most that could be taken, so nobody learns of it from their statement.
 */
final readonly class RequestLoanWriteOff
{
    public function __construct(private TwoOfficials $twoOfficials, private Notifier $notifier, private CurrentGroup $currentGroup) {}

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

            $approval = $this->twoOfficials->request($locked, ApprovalAction::LoanWriteOff, $maker, $reason, [
                'from_guarantors' => $fromGuarantors ? 'yes' : 'no',
            ]);

            if ($fromGuarantors) {
                $this->tellGuarantors($locked);
            }

            return $approval;
        });
    }

    private function tellGuarantors(Loan $loan): void
    {
        $group = $this->currentGroup->get();
        $owed = $loan->principalOutstanding();
        $loan->loadMissing(['member.user', 'guarantors.guarantor.user']);

        foreach ($loan->guarantors->where('status', GuaranteeStatus::Accepted) as $pledge) {
            /** @var LoanGuarantor $pledge */
            $this->notifier->send($pledge->guarantor->user, new GuaranteeCalled(
                $group->id,
                $group->name,
                $loan->member->user->name,
                Money::min($pledge->amount_minor, $owed)->format(),
                taken: false,
            ));
        }
    }
}
