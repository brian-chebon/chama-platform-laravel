<?php

declare(strict_types=1);

use App\Domain\Notifications\Push\FcmPushSender;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// FCM HTTP v1 (SPEC §11): a service account JWT for an access token, then one POST per message.

beforeEach(function (): void {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    $this->publicKey = openssl_pkey_get_details($key)['key'];
    $this->sender = new FcmPushSender(resolve(Factory::class), resolve(Repository::class), 'chama-ledger', 'push@chama-ledger.iam.gserviceaccount.com', $pem);
});

it('signs in with a JWT the key signed, then sends to the token with the deep link', function (): void {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.token', 'expires_in' => 3599]),
        'fcm.googleapis.com/*' => Http::response(['name' => 'projects/chama-ledger/messages/1']),
    ]);

    expect($this->sender->send('device-token', 'Fine of KES 100.00', 'Late', ['path' => '/fines']))->toBeTrue();

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), 'oauth2.googleapis.com')) {
            return false;
        }
        [$header, $claims, $signature] = explode('.', (string) $request['assertion']);
        $decoded = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);
        $valid = openssl_verify("{$header}.{$claims}", base64_decode(strtr($signature, '-_', '+/')), $this->publicKey, OPENSSL_ALGO_SHA256);

        return $valid === 1 && $decoded['iss'] === 'push@chama-ledger.iam.gserviceaccount.com'
            && $decoded['scope'] === 'https://www.googleapis.com/auth/firebase.messaging';
    });
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://fcm.googleapis.com/v1/projects/chama-ledger/messages:send'
        && $request->header('Authorization') === ['Bearer ya29.token']
        && $request['message']['token'] === 'device-token'
        // An object, so an empty one is still {} for Firebase.
        && (array) $request['message']['data'] === ['path' => '/fines']);
});

it('answers false for a token Firebase no longer knows, and throws on other failures for a retry', function (): void {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.token']),
        'fcm.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['status' => 'NOT_FOUND']], 404)
            ->push(['error' => ['status' => 'UNAVAILABLE']], 503),
    ]);

    expect($this->sender->send('gone', 't', 'b'))->toBeFalse()
        ->and(fn () => $this->sender->send('busy', 't', 'b'))->toThrow(RuntimeException::class, '503');
});
