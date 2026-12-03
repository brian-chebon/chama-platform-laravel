<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * How a group collects: a paybill (members enter an account number) or a till (Buy Goods).
 */
enum MpesaKind: string
{
    case Paybill = 'paybill';
    case Till = 'till';

    /** STK Push's TransactionType (SPEC §10). */
    public function transactionType(): string
    {
        return match ($this) {
            self::Paybill => 'CustomerPayBillOnline',
            self::Till => 'CustomerBuyGoodsOnline',
        };
    }
}
