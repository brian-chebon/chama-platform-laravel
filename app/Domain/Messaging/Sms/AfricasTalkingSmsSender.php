<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Sms;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Sends texts through Africa's Talking's messaging API (SPEC §11). The username `sandbox` uses their sandbox, where
 * messages appear in the simulator and nothing is charged.
 *
 * Plain HTTP through Laravel's client, so there is no SDK dependency. The API takes a form post with the `apiKey`
 * header and answers with one status per recipient; codes 100-102 (processed, sent, queued) mean it was accepted.
 */
final readonly class AfricasTalkingSmsSender implements SmsSender
{
    private const array ACCEPTED = [100, 101, 102];

    public function __construct(
        private string $username,
        private string $apiKey,
        private ?string $from = null,
    ) {}

    public function send(string $to, string $message): void
    {
        $form = ['username' => $this->username, 'to' => $to, 'message' => $message];

        if ($this->from !== null && $this->from !== '') {
            $form['from'] = $this->from;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->withHeaders(['apiKey' => $this->apiKey])
                ->timeout(15)
                ->post($this->endpoint(), $form)
                ->throw();
        } catch (RequestException $e) {
            throw new SmsFailed("Africa's Talking answered HTTP {$e->response->status()}.", previous: $e);
        }

        $status = $response->json('SMSMessageData.Recipients.0.statusCode');

        if (! in_array($status, self::ACCEPTED, true)) {
            $reason = $response->json('SMSMessageData.Recipients.0.status') ?? $response->json('SMSMessageData.Message');

            throw new SmsFailed(sprintf(
                "Africa's Talking did not accept the message (%s).",
                is_scalar($reason) ? (string) $reason : 'no reason given',
            ));
        }
    }

    private function endpoint(): string
    {
        return $this->username === 'sandbox'
            ? 'https://api.sandbox.africastalking.com/version1/messaging'
            : 'https://api.africastalking.com/version1/messaging';
    }
}
