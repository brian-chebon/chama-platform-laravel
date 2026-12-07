<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Enums;

/**
 * What a journal entry records (the posting table in SPEC §4). Reports and statements filter on it.
 */
enum EntryType: string
{
    case Contribution = 'contribution';
    case FineCharged = 'fine_charged';
    case FinePaid = 'fine_paid';
    case LoanDisbursed = 'loan_disbursed';
    case ProcessingFee = 'processing_fee';
    case LoanRepayment = 'loan_repayment';
    case GuarantorRecovery = 'guarantor_recovery';
    case LoanWrittenOff = 'loan_written_off';
    case MerryGoRoundContribution = 'mgr_contribution';
    case MerryGoRoundPayout = 'mgr_payout';
    case UnmatchedReceipt = 'unmatched_receipt';
    case ReceiptAllocated = 'receipt_allocated';
    case MpesaCharges = 'mpesa_charges';
    case OpeningBalance = 'opening_balance';
    case Expense = 'expense';
    case Reversal = 'reversal';
}
