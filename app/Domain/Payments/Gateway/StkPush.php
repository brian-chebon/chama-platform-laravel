<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use App\Domain\Identity\PhoneNumber;
use App\Domain\Shared\Money;

/**
 * What to ask for: an amount in whole shillings from one phone, with the reference the member sees on the prompt.
 */
final readonly class StkPush
{
    public function __construct(
        public PhoneNumber $phone,
        public Money $amount,
        public string $accountReference,
        public string $description,
        public string $callbackUrl,
    ) {}

    /** The phone as Daraja wants it: 2547XXXXXXXX, digits only. */
    public function msisdn(): string
    {
        return ltrim($this->phone->e164, '+');
    }

    /** Whole shillings: RequestStkPush refuses amounts with cents before they get here. */
    public function shillings(): int
    {
        return intdiv($this->amount->minor, 100);
    }
}
