<?php

declare(strict_types=1);

use App\Domain\Payments\Enums\MpesaKind;
use App\Domain\Payments\Models\MpesaSetting;
use Tests\Concerns\InteractsWithPayments;

// `mpesa:register-c2b` tells Safaricom where a group's paybill and till payments go (SPEC §10). Daraja refuses URLs
// with certain words in them, so the command checks first and says which word to avoid.

uses(InteractsWithPayments::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    $this->inGroup(fn () => MpesaSetting::query()->create([
        'kind' => MpesaKind::Paybill, 'shortcode' => '600977', 'passkey' => 'passkey', 'consumer_key' => 'key', 'consumer_secret' => 'secret',
    ]));
});

it('registers the group\'s confirmation and validation URLs, without printing the secret', function (): void {
    $secret = config()->string('services.mpesa.callback_secret');

    $this->artisan('mpesa:register-c2b', ['group' => $this->group->slug])
        ->expectsOutput('Registered the C2B URLs for Umoja Women Group (shortcode 600977).')
        ->doesntExpectOutputToContain($secret)
        ->assertSuccessful();

    $registration = $this->gateway()->c2bRegistrations[0];
    expect($this->gateway()->c2bRegistrations)->toHaveCount(1)
        ->and($registration['account']->shortcode)->toBe('600977')
        ->and($registration['confirmation'])->toBe("https://chama.example.com/api/webhooks/c2b/{$secret}/confirmation")
        ->and($registration['validation'])->toBe("https://chama.example.com/api/webhooks/c2b/{$secret}/validation");
});

it('refuses URLs Daraja would refuse, naming the word', function (string $setting, string $value, string $word): void {
    config([$setting => $value]);

    $this->artisan('mpesa:register-c2b', ['group' => $this->group->slug])
        ->expectsOutputToContain("containing \"{$word}\"")
        ->assertFailed();

    expect($this->gateway()->c2bRegistrations)->toBe([]);
})->with([
    'the host' => ['services.mpesa.callback_base_url', 'https://mpesa.chama.example.com', 'mpesa'],
    'the host, any case' => ['services.mpesa.callback_base_url', 'https://SafariCom-tunnel.example.com', 'safaricom'],
    'the secret, by chance' => ['services.mpesa.callback_secret', 'a7f3EXEc9b2d41e08f6a5c3b7d9e1f20', 'exe'],
]);

it('needs HTTPS in production', function (): void {
    config(['services.mpesa.env' => 'production', 'services.mpesa.callback_base_url' => 'http://chama.example.com']);

    $this->artisan('mpesa:register-c2b', ['group' => $this->group->slug])
        ->expectsOutputToContain('HTTPS')
        ->assertFailed();
});

it('reports Safaricom refusing, and an unknown group', function (): void {
    $this->gateway()->refuse('Urls are already registered');

    $this->artisan('mpesa:register-c2b', ['group' => $this->group->slug])
        ->expectsOutputToContain('Urls are already registered')
        ->assertFailed();

    $this->artisan('mpesa:register-c2b', ['group' => 'no-such-group'])
        ->expectsOutput('No group with that slug.')
        ->assertFailed();
});
