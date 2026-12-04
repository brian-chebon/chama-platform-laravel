<?php

declare(strict_types=1);

namespace App\Domain\Loans\Actions;

use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\LoanInstallment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Charges the one-time late penalty (SPEC §7): once an installment's grace days have ended with principal or interest
 * still unpaid, it owes round(unpaid × penalty_bp / 10000), half up, dated the day after the grace ended.
 *
 * Runs daily (`loans:penalties`, 06:15 EAT) in the current group. Each installment is charged at most once, so running
 * it twice, or late, charges nothing extra. The unpaid part is what is unpaid on the day it runs, so a payment that
 * arrives overnight still counts. No journal entry: penalties, like interest, are income when paid (ADR 0004).
 */
final readonly class ApplyLoanPenalties
{
    /**
     * @return int how many installments were penalised
     */
    public function handle(CarbonImmutable $today): int
    {
        $charged = 0;

        $candidates = LoanInstallment::query()
            ->with('loan')
            ->whereNull('penalty_charged_on')
            ->where('due_on', '<', $today->toDateString())
            ->whereHas('loan', fn ($q) => $q->whereIn('status', [LoanStatus::Active, LoanStatus::Defaulted])->where('penalty_bp', '>', 0))
            ->orderBy('due_on')
            ->get();

        foreach ($candidates as $candidate) {
            $graceEnded = CarbonImmutable::parse($candidate->due_on->toDateString())->addDays($candidate->loan->grace_days);

            if ($graceEnded->toDateString() >= $today->toDateString()) {
                continue;
            }

            $charged += DB::transaction(function () use ($candidate, $graceEnded): int {
                $installment = LoanInstallment::query()->with('loan')->lockForUpdate()->whereKey($candidate->getKey())->firstOrFail();

                if ($installment->penalty_charged_on !== null || ! $installment->overdueBase()->isPositive()) {
                    return 0;
                }

                $installment->forceFill([
                    'penalty_minor' => $installment->overdueBase()->basisPoints($installment->loan->penalty_bp),
                    'penalty_charged_on' => $graceEnded->addDay()->toDateString(),
                ])->save();

                return 1;
            });
        }

        return $charged;
    }
}
