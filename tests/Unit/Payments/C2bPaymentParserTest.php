<?php

declare(strict_types=1);

use App\Domain\Payments\Gateway\C2bPayment;
use App\Domain\Payments\Gateway\C2bPaymentParser;
use App\Domain\Payments\Gateway\InvalidCallback;
use Carbon\CarbonImmutable;

// The C2B body (Daraja v2): Daraja's published sample, read defensively (SPEC §10).

function c2bSample(array $overrides = []): array
{
    return [...[
        'TransactionType' => 'Pay Bill',
        'TransID' => 'RKL51ZDR4F',
        'TransTime' => '20231121121325',
        'TransAmount' => '5.00',
        'BusinessShortCode' => '600966',
        'BillRefNumber' => 'Sample Transaction',
        'InvoiceNumber' => '',
        'OrgAccountBalance' => '25.00',
        'ThirdPartyTransID' => '',
        'MSISDN' => '2547 ***** 126',
        'FirstName' => 'NICHOLAS',
        'MiddleName' => '',
        'LastName' => '',
    ], ...$overrides];
}

it('reads the documented v2 sample', function (): void {
    $payment = C2bPaymentParser::parse(c2bSample());

    expect($payment->transId)->toBe('RKL51ZDR4F')
        ->and($payment->transactionType)->toBe('Pay Bill')
        ->and($payment->amount->minor)->toBe(500)
        ->and($payment->paidAt->equalTo(CarbonImmutable::parse('2023-11-21 12:13:25', 'Africa/Nairobi')))->toBeTrue()
        ->and($payment->shortcode)->toBe('600966')
        ->and($payment->billRef)->toBe('Sample Transaction')
        ->and($payment->msisdnMasked)->toBe('2547 ***** 126')
        ->and($payment->firstName)->toBe('NICHOLAS');
});

it('takes amounts and codes as numbers too', function (): void {
    $payment = C2bPaymentParser::parse(c2bSample(['TransAmount' => 1500, 'BusinessShortCode' => 600966, 'TransTime' => 20231121121325]));

    expect($payment->amount->minor)->toBe(150_000)
        ->and($payment->shortcode)->toBe('600966')
        ->and($payment->paidAt->format('Y-m-d H:i:s'))->toBe('2023-11-21 12:13:25');
});

it('has no account number for a till, or when it was left empty', function (): void {
    expect(C2bPaymentParser::parse(c2bSample(['TransactionType' => 'Buy Goods', 'BillRefNumber' => '']))->billRef)->toBeNull()
        ->and(C2bPaymentParser::parse(c2bSample(['BillRefNumber' => null]))->billRef)->toBeNull()
        ->and(C2bPaymentParser::parse(c2bSample(['BillRefNumber' => '  0007 ']))->billRef)->toBe('0007');
});

it('counts a payment without a usable time as received now', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));

    expect(C2bPaymentParser::parse(c2bSample(['TransTime' => 'yesterday']))->paidAt->format('Y-m-d H:i'))->toBe('2026-04-10 09:00');

    CarbonImmutable::setTestNow();
});

it('refuses a body that is not a C2B payment', function (array $overrides, string $reason): void {
    expect(fn (): C2bPayment => C2bPaymentParser::parse(c2bSample($overrides)))->toThrow(InvalidCallback::class, $reason);
})->with([
    'no TransID' => [['TransID' => ''], 'no TransID'],
    'no shortcode' => [['BusinessShortCode' => null], 'no TransID or BusinessShortCode'],
    'no amount' => [['TransAmount' => null], 'no valid TransAmount'],
    'not an amount' => [['TransAmount' => 'KES ten'], 'no valid TransAmount'],
    'zero' => [['TransAmount' => '0.00'], 'not positive'],
]);
