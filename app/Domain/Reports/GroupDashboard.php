<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Domain\Contributions\ContributionArrears;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanInstallment;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The officials' overview of a group (SPEC §16, Dashboard v2): where the money is today, the last twelve months of
 * collections and month-end cash, who is behind on contributions, and the loan book by how late it is. Every figure
 * comes from the journal or the same records the other pages read, so it agrees with the reports.
 *
 * @phpstan-type Month array{month: string, label: string, mpesa: Money, cash: Money, collected: Money, cash_at_end: Money}
 * @phpstan-type Bucket array{key: string, loans: int, principal: Money}
 */
final readonly class GroupDashboard
{
    public const int MONTHS = 12;

    public const int ARREARS_LISTED = 10;

    /** Days-late buckets for the loan book, as [key, first day late, last day late]. */
    private const array AGING = [
        ['current', 0, 0],
        ['1_30', 1, 30],
        ['31_60', 31, 60],
        ['61_90', 61, 90],
        ['over_90', 91, PHP_INT_MAX],
    ];

    public function __construct(
        private CurrentGroup $currentGroup,
        private ContributionArrears $arrears,
        private FinancialStatements $statements,
    ) {}

    /**
     * @return array{
     *     as_of: string,
     *     cash: array{mpesa: Money, cash: Money, total: Money, suspense: Money},
     *     months: list<Month>,
     *     arrears: array{total: Money, members_behind: int, members: list<array{member_id: string, name: string, member_no: string, arrears: Money}>},
     *     loan_book: array{loans: int, outstanding: Money, at_risk: Money, par30_bp: int, aging: list<Bucket>, by_status: array<string, int>},
     * }
     */
    public function build(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();
        [$mpesa, $cash, $suspense] = $this->balancesAt($today, [AccountCode::MpesaPaybill, AccountCode::CashWithTreasurer, AccountCode::UnallocatedReceipts]);

        return [
            'as_of' => $today->toDateString(),
            'cash' => [
                'mpesa' => $mpesa,
                'cash' => $cash,
                'total' => $mpesa->plus($cash),
                // Money in 2900 is in the paybill already but not yet anyone's: officials allocate it (SPEC §10).
                'suspense' => $suspense->negated(),
            ],
            'months' => $this->monthly($today),
            'arrears' => $this->arrearsByMember($today),
            'loan_book' => $this->loanBook($today),
        ];
    }

    /**
     * The last twelve months, oldest first, ending with the current one: contributions counted in each month by how
     * they were paid, and the cash (paybill plus treasurer) at each month's end, or today for the current month.
     *
     * @return list<Month>
     */
    private function monthly(CarbonImmutable $today): array
    {
        $first = $today->startOfMonth()->subMonths(self::MONTHS - 1);
        $cashAccounts = [AccountCode::MpesaPaybill->value, AccountCode::CashWithTreasurer->value];

        $collected = [];

        foreach (Contribution::query()->counted()
            ->whereDate('received_on', '>=', $first->toDateString())
            ->whereDate('received_on', '<=', $today->toDateString())
            ->toBase()->get(['received_on', 'method', 'amount_minor']) as $row) {
            $key = substr((string) $row->received_on, 0, 7).'|'.$row->method;
            $collected[$key] = ($collected[$key] ?? 0) + (int) $row->amount_minor;
        }

        // Cash before the window, then each day's movement inside it, added up month by month below.
        $opening = (int) $this->cashLines($cashAccounts)
            ->where('journal_entries.effective_date', '<', $first->toDateString())
            ->selectRaw('sum(journal_lines.debit_minor) - sum(journal_lines.credit_minor) as net')
            ->value('net');
        $moves = [];

        foreach ($this->cashLines($cashAccounts)
            ->where('journal_entries.effective_date', '>=', $first->toDateString())
            ->where('journal_entries.effective_date', '<=', $today->toDateString())
            ->groupBy('journal_entries.effective_date')
            ->selectRaw('journal_entries.effective_date as day, sum(journal_lines.debit_minor) - sum(journal_lines.credit_minor) as net')
            ->get() as $row) {
            $key = substr((string) $row->day, 0, 7);
            $moves[$key] = ($moves[$key] ?? 0) + (int) $row->net;
        }

        $months = [];
        $running = $opening;

        for ($month = $first; $month->lte($today); $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $mpesa = Money::ofMinor($collected[$key.'|'.PaymentMethod::Mpesa->value] ?? 0);
            $cash = Money::ofMinor($collected[$key.'|'.PaymentMethod::Cash->value] ?? 0);
            $running += $moves[$key] ?? 0;
            $months[] = [
                'month' => $key,
                'label' => $month->translatedFormat('M Y'),
                'mpesa' => $mpesa,
                'cash' => $cash,
                'collected' => $mpesa->plus($cash),
                'cash_at_end' => Money::ofMinor($running),
            ];
        }

        return $months;
    }

    /**
     * Each account's debit-less-credit balance on the day, in the order asked.
     *
     * @param  list<AccountCode>  $codes
     * @return list<Money>
     */
    private function balancesAt(CarbonImmutable $day, array $codes): array
    {
        $codeValues = array_map(fn (AccountCode $code): string => $code->value, $codes);
        $sums = $this->cashLines($codeValues)
            ->where('journal_entries.effective_date', '<=', $day->toDateString())
            ->groupBy('accounts.code')
            ->selectRaw('accounts.code as code, sum(journal_lines.debit_minor) - sum(journal_lines.credit_minor) as net')
            ->get()
            ->mapWithKeys(fn (object $row): array => ['code:'.$row->code => (int) $row->net]);

        return array_map(fn (string $code): Money => Money::ofMinor($sums->get('code:'.$code, 0)), $codeValues);
    }

    /**
     * @param  list<string>  $codes
     * @return Builder
     */
    private function cashLines(array $codes)
    {
        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('accounts.code', $codes)
            ->toBase();
    }

    /**
     * Members behind on any active schedule, most behind first. Paying ahead on one schedule doesn't cover another.
     *
     * @return array{total: Money, members_behind: int, members: list<array{member_id: string, name: string, member_no: string, arrears: Money}>}
     */
    private function arrearsByMember(CarbonImmutable $today): array
    {
        $owed = [];

        foreach (ContributionSchedule::query()->where('active', true)->get() as $schedule) {
            foreach ($this->arrears->forSchedule($schedule, $today) as $memberId => $standing) {
                $owed[$memberId] = ($owed[$memberId] ?? 0) + $standing->arrears()->minor;
            }
        }

        $owed = array_filter($owed, fn (int $minor): bool => $minor > 0);
        arsort($owed);
        $listed = array_slice($owed, 0, self::ARREARS_LISTED, true);
        $members = Membership::query()->with('user:id,name')->whereKey(array_keys($listed))->get()->keyBy('id');

        $rows = [];

        foreach ($listed as $memberId => $minor) {
            $member = $members->get($memberId);

            if ($member instanceof Membership) {
                $rows[] = ['member_id' => $member->id, 'name' => $member->user->name, 'member_no' => $member->member_no, 'arrears' => Money::ofMinor($minor)];
            }
        }

        return ['total' => Money::ofMinor(array_sum($owed)), 'members_behind' => count($owed), 'members' => $rows];
    }

    /**
     * The loan book: PAR30 as on the reports page, principal still owed by how many days the oldest unpaid
     * installment is late, and how many loans are in each status.
     *
     * @return array{loans: int, outstanding: Money, at_risk: Money, par30_bp: int, aging: list<Bucket>, by_status: array<string, int>}
     */
    private function loanBook(CarbonImmutable $today): array
    {
        $portfolio = $this->statements->loanPortfolio($today);
        /** @var array<string, int> $counts */
        $counts = [];
        /** @var array<string, Money> $principals */
        $principals = [];

        foreach (Loan::query()->with('installments')->whereIn('status', [LoanStatus::Active, LoanStatus::Defaulted])->get() as $loan) {
            $principal = $loan->installments->reduce(
                fn (Money $sum, LoanInstallment $i): Money => $sum->plus($i->principal_minor->minus($i->principal_paid_minor)),
                Money::zero(),
            );
            $oldestUnpaid = $loan->installments->filter(fn (LoanInstallment $i): bool => $i->paid_on === null)->min(fn (LoanInstallment $i): string => $i->due_on->toDateString());
            $daysLate = $oldestUnpaid === null ? 0 : max(0, (int) CarbonImmutable::parse($oldestUnpaid)->diffInDays($today, false));
            $key = $this->bucketFor($daysLate);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            $principals[$key] = ($principals[$key] ?? Money::zero())->plus($principal);
        }

        $aging = [];

        foreach (self::AGING as [$key]) {
            $aging[] = ['key' => $key, 'loans' => $counts[$key] ?? 0, 'principal' => $principals[$key] ?? Money::zero()];
        }

        $byStatus = [];

        foreach (Loan::query()->toBase()->selectRaw('status, count(*) as loans')->groupBy('status')->pluck('loans', 'status') as $status => $count) {
            $byStatus[(string) $status] = (int) $count;
        }

        ksort($byStatus);

        return [
            'loans' => $portfolio['loans'],
            'outstanding' => $portfolio['outstanding'],
            'at_risk' => $portfolio['at_risk'],
            'par30_bp' => $portfolio['par30_bp'],
            'aging' => $aging,
            'by_status' => $byStatus,
        ];
    }

    private function bucketFor(int $daysLate): string
    {
        foreach (self::AGING as [$key, $from, $to]) {
            if ($daysLate >= $from && $daysLate <= $to) {
                return $key;
            }
        }

        return 'over_90';
    }
}
