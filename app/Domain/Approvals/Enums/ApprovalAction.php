<?php

declare(strict_types=1);

namespace App\Domain\Approvals\Enums;

/**
 * What an approval decides (SPEC §1: loans, payouts, waivers and allocations need two officials). Each action's
 * decision class checks it was given its own kind of approval.
 */
enum ApprovalAction: string
{
    case FineWaiver = 'fine_waiver';

    /** A second official agrees how a reconciliation issue is closed (SPEC §10, ADR 0011). */
    case IssueResolution = 'issue_resolution';

    /** A second official approves a recommended loan (SPEC §7). */
    case LoanApproval = 'loan_approval';

    /** A second official agrees to write off a defaulted loan (SPEC §7). */
    case LoanWriteOff = 'loan_write_off';

    /** A second official approves paying a member their merry-go-round round (SPEC §8). */
    case MgrPayout = 'mgr_payout';

    /** Moving a paybill or till payment out of 2900 to a member's contribution. */
    case ReceiptAllocation = 'receipt_allocation';
}
