<?php

declare(strict_types=1);

use App\Domain\Identity\PhoneNumber;
use App\Domain\Payments\Enums\MpesaKind;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Gateway\DarajaGateway;
use App\Domain\Payments\Gateway\GatewayRefused;
use App\Domain\Payments\Gateway\GatewayUnavailable;
use App\Domain\Payments\Gateway\MpesaAccount;
use App\Domain\Payments\Gateway\StkPush;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// The Daraja driver against Http::fake (SPEC §10). Paths, body keys and the password formula follow Safaricom's own
// SDK; the response bodies are Daraja's documented samples. Nothing here reaches the network.

const DARAJA = 'https://sandbox.safaricom.co.ke';

beforeEach(function (): void {
    // 15:04:05 in Nairobi: the timestamp must use the 24-hour clock.
    $this->travelTo(CarbonImmutable::parse('2026-04-10 15:04:05', 'Africa/Nairobi'));
    $this->gateway = new DarajaGateway(resolve(Factory::class), cache()->store(), DARAJA);
    $this->paybill = new MpesaAccount(MpesaKind::Paybill, '174379', 'test-passkey', 'consumer-key', 'consumer-secret');
    $this->push = new StkPush(PhoneNumber::parse('0712345678'), Money::parse('1500'), '0002', 'Monthly savin', 'https://chama.example.com/api/webhooks/mpesa/s/stk');
});

function darajaToken(): array
{
    return [DARAJA.'/oauth/v1/generate*' => Http::response(['access_token' => 'token-1', 'expires_in' => '3599'])];
}

function stkAccepted(): array
{
    return [
        'MerchantRequestID' => '29115-34620561-1',
        'CheckoutRequestID' => 'ws_CO_191220191020363925',
        'ResponseCode' => '0',
        'ResponseDescription' => 'Success. Request accepted for processing',
        'CustomerMessage' => 'Success. Request accepted for processing',
    ];
}

it('sends an STK Push with an OAuth token and the documented body', function (): void {
    Http::fake([...darajaToken(), DARAJA.'/mpesa/stkpush/v1/processrequest' => Http::response(stkAccepted())]);

    $accepted = $this->gateway->initiateCollection($this->paybill, $this->push);

    expect($accepted->checkoutRequestId)->toBe('ws_CO_191220191020363925')
        ->and($accepted->merchantRequestId)->toBe('29115-34620561-1');

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), DARAJA.'/oauth/v1/generate?grant_type=client_credentials')
        && $request->method() === 'GET'
        && $request->header('Authorization')[0] === 'Basic '.base64_encode('consumer-key:consumer-secret'));

    Http::assertSent(fn (Request $request): bool => $request->url() === DARAJA.'/mpesa/stkpush/v1/processrequest'
        && $request->header('Authorization')[0] === 'Bearer token-1'
        && $request->data() === [
            'BusinessShortCode' => '174379',
            'Password' => base64_encode('174379test-passkey20260410150405'),
            'Timestamp' => '20260410150405',
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => 1500,
            'PartyA' => '254712345678',
            'PartyB' => '174379',
            'PhoneNumber' => '254712345678',
            'CallBackURL' => 'https://chama.example.com/api/webhooks/mpesa/s/stk',
            'AccountReference' => '0002',
            'TransactionDesc' => 'Monthly savin',
        ]);
});

it('pays a till through Buy Goods, with the till as PartyB', function (): void {
    Http::fake([...darajaToken(), DARAJA.'/mpesa/stkpush/*' => Http::response(stkAccepted())]);
    $till = new MpesaAccount(MpesaKind::Till, '7654321', 'test-passkey', 'consumer-key', 'consumer-secret', tillNumber: '1234567');

    $this->gateway->initiateCollection($till, $this->push);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'stkpush')
        && $request->data()['TransactionType'] === 'CustomerBuyGoodsOnline'
        && $request->data()['BusinessShortCode'] === '7654321'
        && $request->data()['PartyB'] === '1234567');
});

it('caches the token for each Daraja app until shortly before it expires', function (): void {
    Http::fake([...darajaToken(), DARAJA.'/mpesa/stkpush/*' => Http::response(stkAccepted())]);

    $this->gateway->initiateCollection($this->paybill, $this->push);
    $this->gateway->initiateCollection($this->paybill, $this->push);
    $this->travel(3599 - 120 + 1)->seconds();
    $this->gateway->initiateCollection($this->paybill, $this->push);

    Http::assertSentCount(5);
    expect(cache()->has($this->paybill->tokenCacheKey()))->toBeTrue()
        ->and($this->paybill->tokenCacheKey())->not->toContain('consumer-key');
});

it('fetches a fresh token and tries once more when Safaricom rejects the cached one', function (): void {
    Http::fake([
        DARAJA.'/oauth/v1/generate*' => Http::sequence()->push(['access_token' => 'old', 'expires_in' => '3599'])->push(['access_token' => 'new', 'expires_in' => '3599']),
        DARAJA.'/mpesa/stkpush/*' => Http::sequence()->push(['errorCode' => '404.001.03', 'errorMessage' => 'Invalid Access Token'], 401)->push(stkAccepted()),
    ]);

    expect($this->gateway->initiateCollection($this->paybill, $this->push)->checkoutRequestId)->toBe('ws_CO_191220191020363925');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'stkpush') && $request->header('Authorization')[0] === 'Bearer new');
});

it('tells a refusal from an outage', function (Closure $response, string $exception, string $message): void {
    Http::fake([...darajaToken(), DARAJA.'/mpesa/stkpush/*' => $response]);

    expect(fn () => $this->gateway->initiateCollection($this->paybill, $this->push))->toThrow($exception, $message);
})->with([
    'a bad request' => [fn () => Http::response(['requestId' => '1', 'errorCode' => '400.002.02', 'errorMessage' => 'Bad Request - Invalid PhoneNumber'], 400), GatewayRefused::class, "M-Pesa didn't accept the request: Bad Request - Invalid PhoneNumber"],
    'a business error answered with 500' => [fn () => Http::response(['requestId' => '1', 'errorCode' => '500.001.1001', 'errorMessage' => 'Merchant does not exist'], 500), GatewayRefused::class, 'Merchant does not exist'],
    'a non-zero ResponseCode' => [fn () => Http::response([...stkAccepted(), 'ResponseCode' => '1', 'ResponseDescription' => 'Rejected']), GatewayRefused::class, 'Rejected'],
    'a bare 503' => [fn () => Http::response('', 503), GatewayUnavailable::class, 'HTTP 503'],
    'no connection' => [fn (): never => throw new ConnectionException('timed out'), GatewayUnavailable::class, 'no connection to Safaricom'],
]);

it('reports rejected app credentials as a refusal', function (): void {
    Http::fake([DARAJA.'/oauth/v1/generate*' => Http::response(['errorMessage' => 'Invalid credentials'], 400)]);

    expect(fn () => $this->gateway->initiateCollection($this->paybill, $this->push))
        ->toThrow(GatewayRefused::class, "the Daraja app's consumer key or secret was rejected.");
});

it('reads the status query', function (Closure $response, StkStatus $status, ?string $code): void {
    Http::fake([...darajaToken(), DARAJA.'/mpesa/stkpushquery/v1/query' => $response]);

    $outcome = $this->gateway->queryStatus($this->paybill, 'ws_CO_191220191020363925');

    expect($outcome->status)->toBe($status)
        ->and($outcome->resultCode)->toBe($code)
        ->and($outcome->checkoutRequestId)->toBe('ws_CO_191220191020363925')
        ->and($outcome->receipt)->toBeNull();
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'stkpushquery')
        && $request->data() === [
            'BusinessShortCode' => '174379',
            'Password' => base64_encode('174379test-passkey20260410150405'),
            'Timestamp' => '20260410150405',
            'CheckoutRequestID' => 'ws_CO_191220191020363925',
        ]);
})->with([
    'paid' => [fn () => Http::response(['ResponseCode' => '0', 'ResponseDescription' => 'The service request has been accepted successsfully', 'MerchantRequestID' => '1', 'CheckoutRequestID' => 'ws_CO_191220191020363925', 'ResultCode' => '0', 'ResultDesc' => 'The service request is processed successfully.']), StkStatus::Paid, '0'],
    'cancelled' => [fn () => Http::response(['ResponseCode' => '0', 'ResultCode' => '1032', 'ResultDesc' => 'Request cancelled by user']), StkStatus::Failed, '1032'],
    'a numeric ResultCode' => [fn () => Http::response(['ResponseCode' => '0', 'ResultCode' => 1037, 'ResultDesc' => 'DS timeout user cannot be reached']), StkStatus::Failed, '1037'],
    'still being processed' => [fn () => Http::response(['requestId' => '1', 'errorCode' => '500.001.1001', 'errorMessage' => 'The transaction is being processed'], 500), StkStatus::Pending, null],
]);

it('lets a query outage reach the job, which retries', function (): void {
    Http::fake([...darajaToken(), DARAJA.'/mpesa/stkpushquery/*' => Http::response('', 502)]);

    expect(fn () => $this->gateway->queryStatus($this->paybill, 'ws_CO_1'))->toThrow(GatewayUnavailable::class);
});

it('registers C2B URLs on v2, completing payments if validation is unreachable', function (): void {
    Http::fake([...darajaToken(), DARAJA.'/mpesa/c2b/v2/registerurl' => Http::response([
        'OriginatorCoversationID' => '6e86-45dd-91ac-fd5d4178ab523408729',
        'ResponseCode' => '0',
        'ResponseDescription' => 'Success',
    ])]);

    $this->gateway->registerC2bUrls($this->paybill, 'https://chama.example.com/api/webhooks/c2b/s/confirmation', 'https://chama.example.com/api/webhooks/c2b/s/validation');

    Http::assertSent(fn (Request $request): bool => $request->url() === DARAJA.'/mpesa/c2b/v2/registerurl'
        && $request->header('Authorization')[0] === 'Bearer token-1'
        && $request->data() === [
            'ShortCode' => '174379',
            'ResponseType' => 'Completed',
            'ConfirmationURL' => 'https://chama.example.com/api/webhooks/c2b/s/confirmation',
            'ValidationURL' => 'https://chama.example.com/api/webhooks/c2b/s/validation',
        ]);
});

it('reports C2B URLs that are already registered as a refusal', function (): void {
    Http::fake([...darajaToken(), DARAJA.'/mpesa/c2b/v2/registerurl' => Http::response([
        'requestId' => '11728-2929992-1',
        'errorCode' => '500.003.1001',
        'errorMessage' => 'Urls are already registered',
    ], 500)]);

    expect(fn () => $this->gateway->registerC2bUrls($this->paybill, 'https://a.example.com/c', 'https://a.example.com/v'))
        ->toThrow(GatewayRefused::class, 'Urls are already registered');
});

it('reports a C2B registration answering a server error without a reason as unavailable', function (): void {
    Http::fake([...darajaToken(), DARAJA.'/mpesa/c2b/v2/registerurl' => Http::response('', 503)]);

    expect(fn () => $this->gateway->registerC2bUrls($this->paybill, 'https://a.example.com/c', 'https://a.example.com/v'))
        ->toThrow(GatewayUnavailable::class, 'HTTP 503');
});
