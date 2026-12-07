<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Enums;

/**
 * The default chart of accounts every group starts with (SPEC §4).
 */
enum AccountCode: string
{
    case MpesaPaybill = '1000';
    case CashWithTreasurer = '1010';
    case LoansReceivable = '1100';
    case FinesReceivable = '1200';
    case MemberSavings = '2000';
    case MerryGoRoundPot = '2100';
    case WelfareFund = '2200';
    case UnallocatedReceipts = '2900';
    case RetainedEarnings = '3000';
    case InterestIncome = '4000';
    case FinesIncome = '4100';
    case FeesIncome = '4200';
    case MpesaCharges = '5000';
    case OperatingExpenses = '5100';

    /** Principal written off on defaulted loans that the guarantors didn't cover (SPEC §7). */
    case LoanLosses = '5200';

    public function label(): string
    {
        return match ($this) {
            self::MpesaPaybill => 'M-Pesa paybill/till',
            self::CashWithTreasurer => 'Cash with treasurer',
            self::LoansReceivable => 'Loans receivable',
            self::FinesReceivable => 'Fines receivable',
            self::MemberSavings => 'Member savings',
            self::MerryGoRoundPot => 'Merry-go-round pot',
            self::WelfareFund => 'Welfare fund',
            self::UnallocatedReceipts => 'Unallocated receipts (suspense)',
            self::RetainedEarnings => 'Retained earnings',
            self::InterestIncome => 'Interest income',
            self::FinesIncome => 'Fines income',
            self::FeesIncome => 'Fees income',
            self::MpesaCharges => 'M-Pesa and bank charges',
            self::OperatingExpenses => 'Operating expenses',
            self::LoanLosses => 'Loan losses (written off)',
        };
    }

    public function type(): AccountType
    {
        return match ($this->value[0]) {
            '1' => AccountType::Asset,
            '2' => AccountType::Liability,
            '3' => AccountType::Equity,
            '4' => AccountType::Income,
            default => AccountType::Expense,
        };
    }

    /**
     * Accounts whose lines must name a member, so each member's share can be reported.
     */
    public function hasMemberSubledger(): bool
    {
        return in_array($this, [
            self::LoansReceivable,
            self::FinesReceivable,
            self::MemberSavings,
            self::MerryGoRoundPot,
        ], true);
    }
}
