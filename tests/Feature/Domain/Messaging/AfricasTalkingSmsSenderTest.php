<?php

declare(strict_types=1);

use App\Domain\Messaging\Sms\AfricasTalkingSmsSender;
use App\Domain\Messaging\Sms\SmsFailed;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function africasTalkingReply(int $statusCode, string $status): array
{
    return ['SMSMessageData' => [
        'Message' => 'Sent to 1/1',
        'Recipients' => [['statusCode' => $statusCode, 'number' => '+254700000010', 'status' => $status, 'cost' => 'KES 0.8000']],
    ]];
}

it('posts the text to the sandbox when the username is sandbox', function (): void {
    Http::fake(['api.sandbox.africastalking.com/*' => Http::response(africasTalkingReply(101, 'Success'), 201)]);

    new AfricasTalkingSmsSender('sandbox', 'test-key', 'CHAMA')->send('+254700000010', 'Hello');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.sandbox.africastalking.com/version1/messaging'
        && $request->hasHeader('apiKey', 'test-key')
        && $request->isForm()
        && $request['username'] === 'sandbox'
        && $request['to'] === '+254700000010'
        && $request['message'] === 'Hello'
        && $request['from'] === 'CHAMA');
});

it('uses the live API for any other username and leaves out an empty sender ID', function (): void {
    Http::fake(['api.africastalking.com/*' => Http::response(africasTalkingReply(102, 'Queued'), 201)]);

    new AfricasTalkingSmsSender('chama-ledger', 'test-key')->send('+254700000010', 'Hello');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.africastalking.com/version1/messaging'
        && ! isset($request['from']));
});

it('fails when the recipient is refused', function (): void {
    Http::fake(['*' => Http::response(africasTalkingReply(403, 'InvalidPhoneNumber'), 201)]);

    new AfricasTalkingSmsSender('sandbox', 'test-key')->send('+254700000010', 'Hello');
})->throws(SmsFailed::class, 'InvalidPhoneNumber');

it('fails on an HTTP error without leaking the number', function (): void {
    Http::fake(['*' => Http::response('Unauthorized', 401)]);

    try {
        new AfricasTalkingSmsSender('sandbox', 'wrong-key')->send('+254700000010', 'Hello');
        $this->fail('Expected SmsFailed.');
    } catch (SmsFailed $e) {
        expect($e->getMessage())->toBe("Africa's Talking answered HTTP 401.")
            ->not->toContain('254700000010');
    }
});
