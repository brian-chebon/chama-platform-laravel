<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Payments\Exceptions\IssueNotResolvable;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Payments\Models\MpesaStkRequest;

/**
 * M-Pesa receipt codes typed in by officials, from the paybill statement (SPEC §10). A receipt is one payment, so a
 * code already on a prompt or a paybill payment in any group is refused: the database would refuse it on prompts
 * anyway, and a C2B transaction ID is the same code.
 */
final readonly class ReceiptCodes
{
    /**
     * @throws IssueNotResolvable
     */
    public function unused(string $typed): string
    {
        $receipt = strtoupper((string) preg_replace('/\s+/', '', $typed));

        if (preg_match('/^[A-Z0-9]{10}$/', $receipt) !== 1) {
            throw IssueNotResolvable::receiptFormat();
        }

        // Across all groups: uniqueness is global, and nothing about the other group is shown.
        $used = MpesaStkRequest::query()->withoutGlobalScopes()->where('mpesa_receipt', $receipt)->exists()
            || MpesaC2bReceipt::query()->withoutGlobalScopes()->where('trans_id', $receipt)->exists();

        if ($used) {
            throw IssueNotResolvable::receiptUsed($receipt);
        }

        return $receipt;
    }
}
