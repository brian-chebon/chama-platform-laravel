<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Safaricom Daraja: M-Pesa Express (STK Push) and its status query (SPEC §10).
 *
 * Paths, body keys and the password formula match Safaricom's own SDKs (github.com/safaricom/mpesa-php-sdk). The
 * response and callback shapes follow Daraja's published samples. Check them against the sandbox before going live.
 *
 * Nothing here logs a request body: it carries the passkey-derived password and the payer's phone number.
 */
final readonly class DarajaGateway implements PaymentGateway
{
    public const string SANDBOX = 'https://sandbox.safaricom.co.ke';

    public const string PRODUCTION = 'https://api.safaricom.co.ke';

    public function __construct(private Http $http, private Cache $cache, private string $baseUrl) {}

    public function initiateCollection(MpesaAccount $account, StkPush $push): StkPushAccepted
    {
        $response = $this->send($account, '/mpesa/stkpush/v1/processrequest', [
            ...$this->credentials($account),
            'TransactionType' => $account->kind->transactionType(),
            'Amount' => $push->shillings(),
            'PartyA' => $push->msisdn(),
            'PartyB' => $account->partyB(),
            'PhoneNumber' => $push->msisdn(),
            'CallBackURL' => $push->callbackUrl,
            'AccountReference' => $push->accountReference,
            'TransactionDesc' => $push->description,
        ]);

        $checkoutRequestId = $response->json('CheckoutRequestID');

        if (! $response->successful() || (string) $response->json('ResponseCode') !== '0' || ! is_string($checkoutRequestId)) {
            if ($response->serverError() && $response->json('errorCode') === null) {
                throw GatewayUnavailable::because("STK Push answered HTTP {$response->status()}.");
            }

            throw GatewayRefused::because($this->reason($response));
        }

        return new StkPushAccepted(
            (string) $response->json('MerchantRequestID'),
            $checkoutRequestId,
            is_string($response->json('CustomerMessage')) ? $response->json('CustomerMessage') : null,
        );
    }

    public function queryStatus(MpesaAccount $account, string $checkoutRequestId): StkOutcome
    {
        $response = $this->send($account, '/mpesa/stkpushquery/v1/query', [
            ...$this->credentials($account),
            'CheckoutRequestID' => $checkoutRequestId,
        ]);

        $resultCode = $response->json('ResultCode');

        if ($response->successful() && (is_int($resultCode) || is_string($resultCode))) {
            $resultDesc = is_string($response->json('ResultDesc')) ? mb_substr($response->json('ResultDesc'), 0, 255) : null;

            return (string) $resultCode === '0'
                ? StkOutcome::paid($checkoutRequestId, resultDesc: $resultDesc ?? 'The service request is processed successfully.')
                : StkOutcome::failed($checkoutRequestId, (string) $resultCode, $resultDesc);
        }

        // While the person still has the prompt open, the query answers with an error ("The transaction is being
        // processed"). Any answer without a ResultCode settles nothing, so the request stays pending.
        if ($response->json('errorCode') !== null) {
            return StkOutcome::pending($checkoutRequestId, $this->reason($response));
        }

        throw GatewayUnavailable::because("STK query answered HTTP {$response->status()}.");
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function parseCallback(array $payload): StkOutcome
    {
        return StkCallbackParser::parse($payload);
    }

    public function registerC2bUrls(MpesaAccount $account, string $confirmationUrl, string $validationUrl): void
    {
        $response = $this->send($account, '/mpesa/c2b/v2/registerurl', [
            'ShortCode' => $account->shortcode,
            'ResponseType' => 'Completed',
            'ConfirmationURL' => $confirmationUrl,
            'ValidationURL' => $validationUrl,
        ]);

        if ($response->successful() && (string) $response->json('ResponseCode') === '0') {
            return;
        }

        if ($response->clientError() || $response->json('errorCode') !== null) {
            throw GatewayRefused::because($this->reason($response));
        }

        throw GatewayUnavailable::because("C2B URL registration answered HTTP {$response->status()}.");
    }

    /**
     * Shortcode, password and timestamp, as both calls need them. The timestamp is East Africa Time, 24-hour clock.
     *
     * @return array{BusinessShortCode: string, Password: string, Timestamp: string}
     */
    private function credentials(MpesaAccount $account): array
    {
        $timestamp = CarbonImmutable::now('Africa/Nairobi')->format('YmdHis');

        return [
            'BusinessShortCode' => $account->shortcode,
            'Password' => base64_encode($account->shortcode.$account->passkey.$timestamp),
            'Timestamp' => $timestamp,
        ];
    }

    /**
     * POSTs with a cached OAuth token. A 401 means the token was revoked early: fetch a new one and try once more.
     *
     * @param  array<string, mixed>  $body
     */
    private function send(MpesaAccount $account, string $path, array $body): Response
    {
        $response = $this->post($account, $path, $body);

        if ($response->status() === 401) {
            $this->cache->forget($account->tokenCacheKey());
            $response = $this->post($account, $path, $body);
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function post(MpesaAccount $account, string $path, array $body): Response
    {
        try {
            return $this->client()->withToken($this->token($account))->post($path, $body);
        } catch (ConnectionException $e) {
            throw GatewayUnavailable::because('no connection to Safaricom.', $e);
        }
    }

    /**
     * Tokens last about an hour; each Daraja app's is cached in Redis until two minutes before it expires.
     */
    private function token(MpesaAccount $account): string
    {
        $cached = $this->cache->get($account->tokenCacheKey());

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $response = $this->client()
                ->withBasicAuth($account->consumerKey, $account->consumerSecret)
                ->get('/oauth/v1/generate', ['grant_type' => 'client_credentials']);
        } catch (ConnectionException $e) {
            throw GatewayUnavailable::because('no connection to Safaricom.', $e);
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            if ($response->clientError()) {
                throw GatewayRefused::because('the Daraja app\'s consumer key or secret was rejected.');
            }

            throw GatewayUnavailable::because("OAuth answered HTTP {$response->status()}.");
        }

        $expiresIn = $response->json('expires_in');
        $lifetime = is_numeric($expiresIn) ? (int) $expiresIn : 3599;
        $this->cache->put($account->tokenCacheKey(), $token, max(60, $lifetime - 120));

        return $token;
    }

    private function client(): PendingRequest
    {
        return $this->http->baseUrl($this->baseUrl)->acceptJson()->asJson()->connectTimeout(5)->timeout(20);
    }

    private function reason(Response $response): string
    {
        foreach (['errorMessage', 'ResponseDescription', 'ResultDesc'] as $key) {
            $message = $response->json($key);

            if (is_string($message) && $message !== '') {
                return mb_substr($message, 0, 200);
            }
        }

        return "HTTP {$response->status()}";
    }
}
