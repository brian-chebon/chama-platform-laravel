<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Contributions\ContributionArrears;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\LoanInstallment;
use App\Domain\Shared\Money;
use App\Domain\Statements\MemberStatement;
use Carbon\CarbonImmutable;

/**
 * A member's month in figures, from the group's books (SPEC §20c): each of their accounts at the start and end of the
 * month with what went in and out, where they stand on each contribution, and their next loan instalment. One line per
 * figure, in English, formatted here, so the AI only puts them into words and never works anything out.
 */
final readonly class MemberMonthFacts
{
    /** What each member account is called to the member, and what money in and out of it means. */
    private const array ACCOUNTS = [
        AccountCode::MemberSavings->value => ['Savings', 'paid in', 'taken out'],
        AccountCode::LoansReceivable->value => ['Loan balance', 'borrowed or charged', 'repaid'],
        AccountCode::FinesReceivable->value => ['Fines owed', 'charged', 'paid'],
        AccountCode::MerryGoRoundPot->value => ['Merry-go-round', 'paid in', 'received'],
    ];

    public function __construct(
        private MemberStatement $statement,
        private ContributionArrears $arrears,
    ) {}

    /**
     * Inside the member's group (its tenancy).
     *
     * @return list<string>
     */
    public function for(Membership $member, CarbonImmutable $monthStart): array
    {
        $monthEnd = $monthStart->endOfMonth()->startOfDay();
        $monthName = $monthStart->format('F Y');
        $facts = [];

        $statement = $this->statement->build($member, $monthStart, $monthEnd);

        foreach ($statement['accounts'] as $account) {
            [$label, $inWord, $outWord] = self::ACCOUNTS[$account['code']] ?? [$account['name'], 'in', 'out'];
            $in = Money::zero();
            $out = Money::zero();

            foreach ($account['lines'] as $line) {
                if ($line['amount']->isPositive()) {
                    $in = $in->plus($line['amount']);
                } else {
                    $out = $out->plus($line['amount']->abs());
                }
            }

            $facts[] = "{$label}: {$account['opening']->format()} at the start of {$monthName}, "
                ."{$in->format()} {$inWord}, {$out->format()} {$outWord}, {$account['closing']->format()} at the end.";
        }

        if (array_filter($statement['accounts'], fn (array $account): bool => $account['lines'] !== []) === []) {
            $facts[] = "No money moved in the member's accounts in {$monthName}.";
        }

        $schedules = ContributionSchedule::query()->with('overrides')->where('active', true)->orderBy('name')->get();

        foreach ($schedules as $schedule) {
            $standing = $this->arrears->forMember($schedule, $member, $monthEnd);

            $facts[] = match (true) {
                $standing->arrears()->isPositive() => "{$schedule->name}: behind by {$standing->arrears()->format()} at the end of {$monthName}.",
                $standing->advance()->isPositive() => "{$schedule->name}: paid {$standing->advance()->format()} ahead at the end of {$monthName}.",
                default => "{$schedule->name}: up to date at the end of {$monthName}.",
            };
        }

        $next = LoanInstallment::query()
            ->whereNull('paid_on')
            ->whereHas('loan', fn ($q) => $q->where('member_id', $member->getKey())->where('status', LoanStatus::Active))
            ->oldest('due_on')
            ->get()
            ->first(fn (LoanInstallment $installment): bool => ! $installment->isPaid());

        if ($next instanceof LoanInstallment) {
            $due = CarbonImmutable::parse($next->due_on)->format('j F Y');

            $facts[] = $next->due_on->lessThanOrEqualTo($monthEnd)
                ? "Loan instalment overdue: {$next->owed()->format()}, due on {$due}."
                : "Next loan instalment: {$next->owed()->format()}, due on {$due}.";
        }

        return $facts;
    }
}
