<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Domain\Reports\Enums\ReportKind;
use Carbon\CarbonImmutable;

/**
 * A statement as rows of text, the same for a CSV, a spreadsheet and a PDF (SPEC §19): a header row, the accounts, then
 * the totals, whose first cell (the code) is empty. Amounts are plain decimals ("1234.50"), so a spreadsheet reads
 * them as numbers. Headings are in the current language.
 */
final readonly class ReportRows
{
    public function __construct(private FinancialStatements $statements) {}

    /**
     * @return list<list<string>>
     */
    public function for(ReportKind $report, CarbonImmutable $asOf, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($report) {
            ReportKind::TrialBalance => $this->trialBalance($asOf),
            ReportKind::IncomeStatement => $this->incomeStatement($from, $to),
            ReportKind::BalanceSheet => $this->balanceSheet($asOf),
        };
    }

    /**
     * @return list<list<string>>
     */
    private function trialBalance(CarbonImmutable $asOf): array
    {
        $tb = $this->statements->trialBalance($asOf);
        $rows = [[__('Code'), __('Account'), __('Debit'), __('Credit')]];

        foreach ($tb['rows'] as $row) {
            $rows[] = [$row['code'], $row['name'], $row['debit']->toDecimalString(), $row['credit']->toDecimalString()];
        }

        $rows[] = ['', __('Total'), $tb['debit']->toDecimalString(), $tb['credit']->toDecimalString()];

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function incomeStatement(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $is = $this->statements->incomeStatement($from, $to);
        $rows = [[__('Code'), __('Account'), __('Amount')]];

        foreach ([...$is['income'], ...$is['expenses']] as $row) {
            $rows[] = [$row['code'], $row['name'], $row['amount']->toDecimalString()];
        }

        $rows[] = ['', __('Total income'), $is['total_income']->toDecimalString()];
        $rows[] = ['', __('Total expenses'), $is['total_expenses']->toDecimalString()];
        $rows[] = ['', __('Surplus'), $is['surplus']->toDecimalString()];

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function balanceSheet(CarbonImmutable $asOf): array
    {
        $bs = $this->statements->balanceSheet($asOf);
        $rows = [[__('Code'), __('Account'), __('Amount')]];

        foreach ([...$bs['assets'], ...$bs['liabilities'], ...$bs['equity']] as $row) {
            $rows[] = [$row['code'], $row['name'], $row['amount']->toDecimalString()];
        }

        $rows[] = ['', __('Surplus to date'), $bs['surplus_to_date']->toDecimalString()];
        $rows[] = ['', __('Total assets'), $bs['total_assets']->toDecimalString()];
        $rows[] = ['', __('Total liabilities, equity and surplus'), $bs['total_funding']->toDecimalString()];

        return $rows;
    }
}
