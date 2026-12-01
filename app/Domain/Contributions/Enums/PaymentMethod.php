<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Enums;

use App\Domain\Ledger\Enums\AccountCode;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Mpesa = 'mpesa';

    /**
     * Where the money sits once received (SPEC §4): the paybill/till for M-Pesa, the treasurer for cash.
     */
    public function receivingAccount(): AccountCode
    {
        return match ($this) {
            self::Cash => AccountCode::CashWithTreasurer,
            self::Mpesa => AccountCode::MpesaPaybill,
        };
    }
}
