<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Reads the body Safaricom posts to the C2B validation and confirmation URLs (Daraja v2):
 *
 *     {"TransactionType": "Pay Bill", "TransID": "RKL51ZDR4F", "TransTime": "20231121121325", "TransAmount": "5.00",
 *      "BusinessShortCode": "600966", "BillRefNumber": "0007", "InvoiceNumber": "", "OrgAccountBalance": "25.00",
 *      "ThirdPartyTransID": "", "MSISDN": "2547 ***** 126", "FirstName": "NICHOLAS", "MiddleName": "", "LastName": ""}
 *
 * Only what reconciliation needs is kept: the masked number and the first name, never the other names or the paybill's
 * balance. The field shapes come from Daraja's published samples and must be checked in the sandbox (SPEC §10).
 */
final class C2bPaymentParser
{
    /**
     * @param  array<array-key, mixed>  $payload
     *
     * @throws InvalidCallback
     */
    public static function parse(array $payload): C2bPayment
    {
        $transId = MpesaValues::text($payload['TransID'] ?? null, 32);
        $shortcode = MpesaValues::text($payload['BusinessShortCode'] ?? null, 16);

        if ($transId === null || $shortcode === null) {
            throw InvalidCallback::c2b('no TransID or BusinessShortCode.');
        }

        try {
            $amount = MpesaValues::amount($payload['TransAmount'] ?? null);
        } catch (InvalidArgumentException) {
            throw InvalidCallback::c2b('no valid TransAmount.');
        }

        if (! $amount->isPositive()) {
            throw InvalidCallback::c2b('TransAmount is not positive.');
        }

        return new C2bPayment(
            transId: $transId,
            transactionType: MpesaValues::text($payload['TransactionType'] ?? null, 32) ?? 'Pay Bill',
            amount: $amount,
            // A confirmation without a usable time is still money received; count it as now.
            paidAt: MpesaValues::time($payload['TransTime'] ?? null) ?? CarbonImmutable::now('Africa/Nairobi'),
            shortcode: $shortcode,
            billRef: MpesaValues::text($payload['BillRefNumber'] ?? null, 64),
            msisdnMasked: MpesaValues::text($payload['MSISDN'] ?? null, 32),
            firstName: MpesaValues::text($payload['FirstName'] ?? null, 64),
        );
    }
}
