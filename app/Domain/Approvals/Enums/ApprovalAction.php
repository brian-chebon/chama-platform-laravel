<?php

declare(strict_types=1);

namespace App\Domain\Approvals\Enums;

/**
 * What an approval decides (SPEC §1: loans, payouts, waivers and allocations need two officials). Only fine waivers
 * exist so far; the others join as their features land.
 */
enum ApprovalAction: string
{
    case FineWaiver = 'fine_waiver';

    /** A second official approves a recommended loan (SPEC §7). */
    case LoanApproval = 'loan_approval';
}
