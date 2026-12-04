<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Reads the body Safaricom posts to the CallBackURL:
 *
 *     {"Body": {"stkCallback": {"MerchantRequestID": "…", "CheckoutRequestID": "ws_CO_…", "ResultCode": 0,
 *       "ResultDesc": "…", "CallbackMetadata": {"Item": [{"Name": "Amount", "Value": 1500}, …]}}}}
 *
 * Items are read by Name, never by position, and a failed payment has no CallbackMetadata at all. The payer's phone
 * number is in the items too; it is deliberately not read.
 */
final class StkCallbackParser
{
    /**
     * @param  array<array-key, mixed>  $payload
     */
    public static function parse(array $payload): StkOutcome
    {
        $callback = $payload['Body']['stkCallback'] ?? null;

        if (! is_array($callback)) {
            throw InvalidCallback::because('no Body.stkCallback.');
        }

        $checkoutRequestId = $callback['CheckoutRequestID'] ?? null;
        $resultCode = $callback['ResultCode'] ?? null;

        if (! is_string($checkoutRequestId) || $checkoutRequestId === '' || strlen($checkoutRequestId) > 64) {
            throw InvalidCallback::because('no CheckoutRequestID.');
        }

        if (! is_int($resultCode) && ! is_string($resultCode)) {
            throw InvalidCallback::because('no ResultCode.');
        }

        $resultDesc = is_string($callback['ResultDesc'] ?? null) ? mb_substr($callback['ResultDesc'], 0, 255) : null;

        if ((string) $resultCode !== '0') {
            return StkOutcome::failed($checkoutRequestId, (string) $resultCode, $resultDesc);
        }

        $items = self::items($callback);
        $receipt = $items['MpesaReceiptNumber'] ?? null;

        if (! is_string($receipt) || preg_match('/^[A-Z0-9]{6,32}$/', $receipt) !== 1) {
            throw InvalidCallback::because('a successful payment without a valid MpesaReceiptNumber.');
        }

        return StkOutcome::paid(
            $checkoutRequestId,
            $receipt,
            self::amount($items['Amount'] ?? null),
            self::paidAt($items['TransactionDate'] ?? null),
            $resultDesc ?? 'The service request is processed successfully.',
        );
    }

    /**
     * @param  array<array-key, mixed>  $callback
     * @return array<string, mixed>
     */
    private static function items(array $callback): array
    {
        $items = [];

        foreach ((array) ($callback['CallbackMetadata']['Item'] ?? []) as $item) {
            if (is_array($item) && is_string($item['Name'] ?? null) && array_key_exists('Value', $item)) {
                $items[$item['Name']] = $item['Value'];
            }
        }

        return $items;
    }

    private static function amount(mixed $value): Money
    {
        try {
            return MpesaValues::amount($value);
        } catch (InvalidArgumentException) {
            throw InvalidCallback::because('a successful payment without a valid Amount.');
        }
    }

    private static function paidAt(mixed $value): ?CarbonImmutable
    {
        return MpesaValues::time($value);
    }
}
