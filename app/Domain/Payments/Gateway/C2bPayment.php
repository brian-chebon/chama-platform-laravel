<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * A payment straight to a paybill or till, as Safaricom reports it to the validation and confirmation URLs.
 */
final readonly class C2bPayment
{
    public function __construct(
        public string $transId,
        public string $transactionType,
        public Money $amount,
        public CarbonImmutable $paidAt,
        public string $shortcode,
        /** The account number the payer typed; null for a till, or when left empty. */
        public ?string $billRef,
        public ?string $msisdnMasked,
        public ?string $firstName,
    ) {}
}
