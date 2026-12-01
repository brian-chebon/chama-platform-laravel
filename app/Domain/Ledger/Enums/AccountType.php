<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Enums;

enum AccountType: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Income = 'income';
    case Expense = 'expense';

    /**
     * +1 for accounts that normally carry a debit balance (assets, expenses), -1 for the rest.
     *
     * Balances are stored as debit minus credit; multiplying by this sign gives the balance a person expects to see,
     * for example member savings as a positive number.
     */
    public function sign(): int
    {
        return match ($this) {
            self::Asset, self::Expense => 1,
            self::Liability, self::Equity, self::Income => -1,
        };
    }
}
