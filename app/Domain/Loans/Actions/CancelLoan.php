<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\Loan;
use Illuminate\Support\Facades\DB;

/**
 * Withdraws a loan before any money goes out (SPEC §7). Its pledges stop locking savings, and an approval still
 * waiting is closed as withdrawn, so it doesn't sit in the officials' inbox.
 */
final readonly class CancelLoan
{
    /**
     * @throws InvalidLoan
     */
    public function handle(Loan $loan): Loan
    {
        return DB::transaction(function () use ($loan): Loan {
            $locked = Loan::query()->lockForUpdate()->whereKey($loan->getKey())->firstOrFail();

            if (! $locked->status->isCancellable()) {
                throw InvalidLoan::wrongStatus(__('cancelled'), __($locked->status->value));
            }

            $locked->approvals()->where('status', ApprovalStatus::Pending)->update([
                'status' => ApprovalStatus::Rejected,
                'decision_note' => 'Withdrawn: the loan was cancelled.',
                'decided_at' => now(),
            ]);

            $locked->forceFill(['status' => LoanStatus::Cancelled, 'cancelled_at' => now()])->save();

            return $locked;
        });
    }
}
