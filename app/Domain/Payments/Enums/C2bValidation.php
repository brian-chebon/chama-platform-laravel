<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * The answer to Safaricom's validation request, sent before the payer's money moves. The codes are Daraja's own.
 */
enum C2bValidation: string
{
    case Accept = '0';

    /** The account number is not a member of this group who can contribute. */
    case InvalidAccount = 'C2B00012';

    case InvalidAmount = 'C2B00013';

    public function accepted(): bool
    {
        return $this === self::Accept;
    }

    /**
     * @return array{ResultCode: string, ResultDesc: string}
     */
    public function response(): array
    {
        return ['ResultCode' => $this->value, 'ResultDesc' => $this->accepted() ? 'Accepted' : 'Rejected'];
    }
}
