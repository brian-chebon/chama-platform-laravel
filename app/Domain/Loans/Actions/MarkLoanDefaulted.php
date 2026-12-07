<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\Loan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * An official marks an active loan defaulted once its oldest unpaid installment is 90 days late (SPEC §7). Nothing is
 * posted: the borrower still owes it, can still repay it, and can borrow again only after it is settled. A defaulted
 * loan can then be written off by two officials.
 */
final readonly class MarkLoanDefaulted
{
    /** How late the oldest unpaid installment must be, in days, the usual PAR90 line. */
    public const int AFTER_DAYS = 90;

    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * @throws InvalidLoan
     */
    public function handle(Loan $loan, Membership $official, ?CarbonImmutable $today = null): Loan
    {
        $today ??= CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();

        if (! $official->isOfficial() || ! $official->isActive()) {
            throw InvalidLoan::notOfficial();
        }

        return DB::transaction(function () use ($loan, $official, $today): Loan {
            $locked = Loan::query()->with('installments')->lockForUpdate()->whereKey($loan->getKey())->firstOrFail();

            if ($locked->status !== LoanStatus::Active) {
                throw InvalidLoan::wrongStatus(__('marked defaulted'), __($locked->status->value));
            }

            if ($locked->member_id === $official->getKey()) {
                throw InvalidLoan::borrowerDecides();
            }

            $late = $locked->daysLate($today);

            if ($late < self::AFTER_DAYS) {
                throw InvalidLoan::notLateEnough(self::AFTER_DAYS, $late);
            }

            $locked->forceFill(['status' => LoanStatus::Defaulted, 'defaulted_on' => $today->toDateString()])->save();

            return $locked;
        });
    }
}
