<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * What a callback or a status query says about one prompt.
 *
 * A status query reports the result code only: no receipt and no amount. Settling then falls back to the requested
 * amount, and the receipt stays empty until reconciliation finds it.
 */
final readonly class StkOutcome
{
    private function __construct(
        public string $checkoutRequestId,
        public StkStatus $status,
        public ?string $resultCode = null,
        public ?string $resultDesc = null,
        public ?string $receipt = null,
        public ?Money $amount = null,
        public ?CarbonImmutable $paidAt = null,
    ) {}

    public static function paid(string $checkoutRequestId, ?string $receipt = null, ?Money $amount = null, ?CarbonImmutable $paidAt = null, string $resultDesc = 'The service request is processed successfully.'): self
    {
        return new self($checkoutRequestId, StkStatus::Paid, '0', $resultDesc, $receipt, $amount, $paidAt);
    }

    public static function failed(string $checkoutRequestId, string $resultCode, ?string $resultDesc): self
    {
        return new self($checkoutRequestId, StkStatus::Failed, $resultCode, $resultDesc);
    }

    /** Safaricom doesn't know yet: the person may still be typing their PIN. */
    public static function pending(string $checkoutRequestId, ?string $resultDesc = null): self
    {
        return new self($checkoutRequestId, StkStatus::Pending, null, $resultDesc);
    }
}
