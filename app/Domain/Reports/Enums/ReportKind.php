<?php

declare(strict_types=1);

namespace App\Domain\Reports\Enums;

/**
 * The statements that can be downloaded or exported (SPEC §19).
 */
enum ReportKind: string
{
    case TrialBalance = 'trial-balance';
    case IncomeStatement = 'income-statement';
    case BalanceSheet = 'balance-sheet';

    /** In the current language. */
    public function label(): string
    {
        return match ($this) {
            self::TrialBalance => __('Trial balance'),
            self::IncomeStatement => __('Income statement'),
            self::BalanceSheet => __('Balance sheet'),
        };
    }

    /** The income statement covers a period; the other two are balances on one day. */
    public function isPeriod(): bool
    {
        return $this === self::IncomeStatement;
    }
}
