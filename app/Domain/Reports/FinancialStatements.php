<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\AccountType;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanInstallment;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * The current group's statements, from the journal itself (SPEC §5, §19), so any date or period can be asked for and
 * reversals net out. Cash basis (ADR 0004): interest and fines count when they are posted.
 *
 * - Trial balance: each account's net debit or credit as of a day; the two columns are equal.
 * - Income statement: income less expenses over a period.
 * - Balance sheet: assets, and what funds them (liabilities, equity, and the surplus to date, since the books are not
 *   closed into retained earnings yet); the two sides are equal.
 * - Loan portfolio: what is lent out, and PAR30, the share of it on loans with an installment more than 30 days overdue.
 *
 * @phpstan-type Row array{code: string, name: string, amount: Money}
 */
final readonly class FinancialStatements
{
    /**
     * @return array{as_of: string, rows: list<array{code: string, name: string, debit: Money, credit: Money}>, debit: Money, credit: Money}
     */
    public function trialBalance(CarbonImmutable $asOf): array
    {
        $rows = [];
        $debit = Money::zero();
        $credit = Money::zero();

        foreach ($this->movements(null, $asOf) as [$code, $net]) {
            $rows[] = [
                'code' => $code,
                'name' => $this->name($code),
                'debit' => $net->isPositive() ? $net : Money::zero(),
                'credit' => $net->isNegative() ? $net->negated() : Money::zero(),
            ];
            $debit = $net->isPositive() ? $debit->plus($net) : $debit;
            $credit = $net->isNegative() ? $credit->plus($net->negated()) : $credit;
        }

        return ['as_of' => $asOf->toDateString(), 'rows' => $rows, 'debit' => $debit, 'credit' => $credit];
    }

    /**
     * @return array{from: string, to: string, income: list<Row>, expenses: list<Row>, total_income: Money, total_expenses: Money, surplus: Money}
     */
    public function incomeStatement(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $movements = $this->movements($from, $to);
        $income = $this->section($movements, AccountType::Income);
        $expenses = $this->section($movements, AccountType::Expense);
        $totalIncome = $this->total($income);
        $totalExpenses = $this->total($expenses);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'income' => $income,
            'expenses' => $expenses,
            'total_income' => $totalIncome,
            'total_expenses' => $totalExpenses,
            'surplus' => $totalIncome->minus($totalExpenses),
        ];
    }

    /**
     * @return array{as_of: string, assets: list<Row>, liabilities: list<Row>, equity: list<Row>, total_assets: Money, total_liabilities: Money, total_equity: Money, surplus_to_date: Money, total_funding: Money}
     */
    public function balanceSheet(CarbonImmutable $asOf): array
    {
        $movements = $this->movements(null, $asOf);
        $assets = $this->section($movements, AccountType::Asset);
        $liabilities = $this->section($movements, AccountType::Liability);
        $equity = $this->section($movements, AccountType::Equity);
        $surplus = $this->total($this->section($movements, AccountType::Income))->minus($this->total($this->section($movements, AccountType::Expense)));
        $totalLiabilities = $this->total($liabilities);
        $totalEquity = $this->total($equity);

        return [
            'as_of' => $asOf->toDateString(),
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets' => $this->total($assets),
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'surplus_to_date' => $surplus,
            'total_funding' => $totalLiabilities->plus($totalEquity)->plus($surplus),
        ];
    }

    /**
     * @return array{as_of: string, loans: int, outstanding: Money, at_risk: Money, par30_bp: int}
     */
    public function loanPortfolio(CarbonImmutable $asOf): array
    {
        $outstanding = Money::zero();
        $atRisk = Money::zero();
        $count = 0;
        $late = $asOf->subDays(30)->toDateString();
        $loans = Loan::query()->with('installments')->whereIn('status', [LoanStatus::Active, LoanStatus::Defaulted])->get();

        foreach ($loans as $loan) {
            $principal = $loan->installments->reduce(
                fn (Money $sum, LoanInstallment $i): Money => $sum->plus($i->principal_minor->minus($i->principal_paid_minor)),
                Money::zero(),
            );
            $overdue = $loan->installments->contains(fn (LoanInstallment $i): bool => $i->paid_on === null && $i->due_on->toDateString() < $late);
            $outstanding = $outstanding->plus($principal);
            $atRisk = $overdue ? $atRisk->plus($principal) : $atRisk;
            $count++;
        }

        return [
            'as_of' => $asOf->toDateString(),
            'loans' => $count,
            'outstanding' => $outstanding,
            'at_risk' => $atRisk,
            'par30_bp' => $outstanding->isZero() ? 0 : intdiv($atRisk->minor * 10_000, $outstanding->minor),
        ];
    }

    /**
     * Each of the group's accounts, in code order, with its net movement (debit less credit) over the dates. A list of
     * pairs, since PHP would turn codes like "1000" into integer keys.
     *
     * @return list<array{string, Money}>
     */
    private function movements(?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sums = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journal_entries.effective_date', '<=', $to->toDateString())
            ->when($from instanceof CarbonImmutable, fn ($q) => $q->where('journal_entries.effective_date', '>=', $from?->toDateString()))
            ->groupBy('accounts.code')
            ->selectRaw('accounts.code as code, sum(journal_lines.debit_minor) as debits, sum(journal_lines.credit_minor) as credits')
            ->toBase()
            ->get()
            ->keyBy('code');

        $movements = [];

        foreach (Account::query()->orderBy('code')->pluck('code') as $code) {
            $row = $sums->get($code);
            $movements[] = [(string) $code, Money::ofMinor((int) ($row->debits ?? 0) - (int) ($row->credits ?? 0))];
        }

        return $movements;
    }

    /**
     * The accounts of one type, each signed so that its normal balance is positive (SPEC §5).
     *
     * @param  list<array{string, Money}>  $movements
     * @return list<Row>
     */
    private function section(array $movements, AccountType $type): array
    {
        $rows = [];

        foreach ($movements as [$code, $net]) {
            $account = AccountCode::tryFrom($code);

            if ($account?->type() === $type || ($account === null && $this->typeOf($code) === $type)) {
                $rows[] = ['code' => $code, 'name' => $this->name($code), 'amount' => Money::ofMinor($net->minor * $type->sign())];
            }
        }

        return $rows;
    }

    private function name(string $code): string
    {
        return __(AccountCode::tryFrom($code)?->label() ?? $code);
    }

    private function typeOf(string $code): AccountType
    {
        return match ($code[0] ?? '5') {
            '1' => AccountType::Asset,
            '2' => AccountType::Liability,
            '3' => AccountType::Equity,
            '4' => AccountType::Income,
            default => AccountType::Expense,
        };
    }

    /**
     * @param  list<Row>  $rows
     */
    private function total(array $rows): Money
    {
        return array_reduce($rows, fn (Money $sum, array $row): Money => $sum->plus($row['amount']), Money::zero());
    }
}
