<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * What needs an official's attention (SPEC §10). The nightly reconciliation job adds more kinds.
 */
enum ReconciliationIssueType: string
{
    /** A paybill or till payment sitting in 2900 until it is allocated. */
    case UnallocatedReceipt = 'unallocated_receipt';
}
