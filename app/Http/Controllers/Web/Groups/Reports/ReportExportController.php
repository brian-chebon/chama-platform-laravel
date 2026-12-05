<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reports;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Reports\FinancialStatements;
use App\Domain\Shared\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportPeriodRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A statement as CSV, for a spreadsheet or the auditor (SPEC §19). Amounts are plain decimals ("1234.50"), so a
 * spreadsheet reads them as numbers.
 */
final class ReportExportController extends Controller
{
    public function __invoke(ReportPeriodRequest $request, string $report, FinancialStatements $statements, CurrentGroup $currentGroup): StreamedResponse
    {
        Gate::authorize('view-reports');
        $rows = match ($report) {
            'trial-balance' => $this->trialBalance($statements->trialBalance($request->asOf())),
            'income-statement' => $this->incomeStatement($statements->incomeStatement($request->from(), $request->to())),
            'balance-sheet' => $this->balanceSheet($statements->balanceSheet($request->asOf())),
            default => abort(404),
        };
        $name = Str::slug($currentGroup->get()->name)."-{$report}-".($report === 'income-statement' ? $request->to() : $request->asOf())->toDateString().'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            foreach ($rows as $row) {
                fputcsv($out, $row, escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array{rows: list<array{code: string, name: string, debit: Money, credit: Money}>, debit: Money, credit: Money}  $tb
     * @return list<list<string>>
     */
    private function trialBalance(array $tb): array
    {
        $rows = [[__('Code'), __('Account'), __('Debit'), __('Credit')]];

        foreach ($tb['rows'] as $row) {
            $rows[] = [$row['code'], $row['name'], $row['debit']->toDecimalString(), $row['credit']->toDecimalString()];
        }

        $rows[] = ['', __('Total'), $tb['debit']->toDecimalString(), $tb['credit']->toDecimalString()];

        return $rows;
    }

    /**
     * @param  array{income: list<array{code: string, name: string, amount: Money}>, expenses: list<array{code: string, name: string, amount: Money}>, total_income: Money, total_expenses: Money, surplus: Money}  $is
     * @return list<list<string>>
     */
    private function incomeStatement(array $is): array
    {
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
     * @param  array{assets: list<array{code: string, name: string, amount: Money}>, liabilities: list<array{code: string, name: string, amount: Money}>, equity: list<array{code: string, name: string, amount: Money}>, total_assets: Money, surplus_to_date: Money, total_funding: Money}  $bs
     * @return list<list<string>>
     */
    private function balanceSheet(array $bs): array
    {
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
