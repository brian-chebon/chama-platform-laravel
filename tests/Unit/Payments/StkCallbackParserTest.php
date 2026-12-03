<?php

declare(strict_types=1);

use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Gateway\InvalidCallback;
use App\Domain\Payments\Gateway\StkCallbackParser;
use App\Domain\Payments\Gateway\StkOutcome;

// Daraja's STK callback, read defensively: items by Name, numbers that may be floats or strings, no metadata on failure.

function stkCallback(array $overrides = [], ?array $items = null): array
{
    return ['Body' => ['stkCallback' => [
        'MerchantRequestID' => '29115-34620561-1',
        'CheckoutRequestID' => 'ws_CO_191220191020363925',
        'ResultCode' => 0,
        'ResultDesc' => 'The service request is processed successfully.',
        'CallbackMetadata' => ['Item' => $items ?? [
            ['Name' => 'Amount', 'Value' => 1.00],
            ['Name' => 'MpesaReceiptNumber', 'Value' => 'NLJ7RT61SV'],
            ['Name' => 'TransactionDate', 'Value' => 20191219102115],
            ['Name' => 'PhoneNumber', 'Value' => 254708374149],
        ]],
        ...$overrides,
    ]]];
}

it('reads a successful payment', function (): void {
    $outcome = StkCallbackParser::parse(stkCallback());

    expect($outcome->status)->toBe(StkStatus::Paid)
        ->and($outcome->checkoutRequestId)->toBe('ws_CO_191220191020363925')
        ->and($outcome->receipt)->toBe('NLJ7RT61SV')
        ->and($outcome->amount?->minor)->toBe(100)
        ->and($outcome->paidAt?->toIso8601String())->toBe('2019-12-19T10:21:15+03:00')
        ->and($outcome->resultCode)->toBe('0');
});

it('reads the items by name, in any order, with a Balance that has no value', function (): void {
    $outcome = StkCallbackParser::parse(stkCallback(items: [
        ['Name' => 'PhoneNumber', 'Value' => 254708374149],
        ['Name' => 'Balance'],
        ['Name' => 'TransactionDate', 'Value' => '20260410090130'],
        ['Name' => 'MpesaReceiptNumber', 'Value' => 'TDA1B2C3D4'],
        ['Name' => 'Amount', 'Value' => '2500'],
    ]));

    expect($outcome->receipt)->toBe('TDA1B2C3D4')->and($outcome->amount?->minor)->toBe(250_000);
});

it('takes amounts as whole numbers, floats or strings without using float arithmetic', function (mixed $value, int $minor): void {
    $outcome = StkCallbackParser::parse(stkCallback(items: [
        ['Name' => 'Amount', 'Value' => $value],
        ['Name' => 'MpesaReceiptNumber', 'Value' => 'NLJ7RT61SV'],
    ]));

    expect($outcome->amount?->minor)->toBe($minor)->and($outcome->paidAt)->toBeNull();
})->with([
    [1500, 150_000],
    [1500.0, 150_000],
    [249999.0, 24_999_900],
    ['1500.00', 150_000],
]);

it('reads a failure, which has no metadata, with a string or numeric code', function (mixed $code): void {
    $body = stkCallback(['ResultCode' => $code, 'ResultDesc' => 'Request cancelled by user']);
    unset($body['Body']['stkCallback']['CallbackMetadata']);

    $outcome = StkCallbackParser::parse($body);

    expect($outcome->status)->toBe(StkStatus::Failed)
        ->and($outcome->resultCode)->toBe('1032')
        ->and($outcome->resultDesc)->toBe('Request cancelled by user')
        ->and($outcome->receipt)->toBeNull();
})->with([1032, '1032']);

it('refuses what isn\'t a usable callback', function (array $body, string $reason): void {
    expect(fn (): StkOutcome => StkCallbackParser::parse($body))->toThrow(InvalidCallback::class, $reason);
})->with([
    'no stkCallback' => [['Body' => []], 'no Body.stkCallback'],
    'no CheckoutRequestID' => [stkCallback(['CheckoutRequestID' => null]), 'no CheckoutRequestID'],
    'no ResultCode' => [stkCallback(['ResultCode' => null]), 'no ResultCode'],
    'success without a receipt' => [stkCallback(items: [['Name' => 'Amount', 'Value' => 1]]), 'without a valid MpesaReceiptNumber'],
    'a receipt that isn\'t one' => [stkCallback(items: [['Name' => 'Amount', 'Value' => 1], ['Name' => 'MpesaReceiptNumber', 'Value' => "x'; drop"]]), 'without a valid MpesaReceiptNumber'],
    'success without an amount' => [stkCallback(items: [['Name' => 'MpesaReceiptNumber', 'Value' => 'NLJ7RT61SV']]), 'without a valid Amount'],
]);
