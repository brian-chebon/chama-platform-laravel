<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as Http;
use RuntimeException;

/**
 * Firebase Cloud Messaging, HTTP v1 (SPEC §11), with no SDK: a service account's key signs a JWT (RS256), Google
 * trades it for an access token, cached just under its hour, and each message is one POST.
 *
 * A token Firebase reports unregistered (404, or 400 with UNREGISTERED or INVALID_ARGUMENT for the token) answers false.
 * Any other failure throws, so the queued notification is retried.
 */
final readonly class FcmPushSender implements PushSender
{
    private const string SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function __construct(
        private Http $http,
        private Cache $cache,
        private string $projectId,
        private string $clientEmail,
        private string $privateKey,
    ) {}

    public function send(string $token, string $title, string $body, array $data = []): bool
    {
        $response = $this->http->withToken($this->accessToken())
            ->acceptJson()
            ->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send", [
                'message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => (object) $data,
                    'android' => ['priority' => 'high'],
                ],
            ]);

        if ($response->successful()) {
            return true;
        }

        $status = (string) $response->json('error.status', '');
        $details = (string) json_encode($response->json('error.details', []));

        if ($response->status() === 404 || $status === 'UNREGISTERED' || str_contains($details, 'UNREGISTERED')) {
            return false;
        }

        throw new RuntimeException("FCM answered HTTP {$response->status()} {$status}.");
    }

    private function accessToken(): string
    {
        /** @var string */
        return $this->cache->remember("fcm-token:{$this->clientEmail}", 3300, function (): string {
            $response = $this->http->asForm()->timeout(10)->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->assertion(),
            ]);
            $token = $response->json('access_token');

            if (! $response->successful() || ! is_string($token)) {
                throw new RuntimeException("Google refused the FCM service account (HTTP {$response->status()}).");
            }

            return $token;
        });
    }

    /**
     * The signed JWT Google's token endpoint asks for (RFC 7523).
     */
    private function assertion(): string
    {
        $now = time();
        $segments = [
            $this->base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64Url((string) json_encode([
                'iss' => $this->clientEmail,
                'scope' => self::SCOPE,
                'aud' => self::TOKEN_URL,
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];
        $input = implode('.', $segments);

        if (! openssl_sign($input, $signature, $this->privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The FCM service account key could not sign.');
        }

        return $input.'.'.$this->base64Url($signature);
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
