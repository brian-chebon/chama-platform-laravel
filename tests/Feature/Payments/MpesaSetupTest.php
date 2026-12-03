<?php

declare(strict_types=1);

use App\Demo\DemoMode;
use App\Domain\Payments\Enums\MpesaKind;
use App\Domain\Payments\Exceptions\PaymentRefused;
use App\Domain\Payments\Gateway\DarajaGateway;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Models\MpesaSetting;
use App\Domain\Payments\MpesaAccounts;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithGroups;

// Which driver runs, and which paybill a group collects into (SPEC §2, §10).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->actingInGroup($this->createGroupWithChart());
    $this->app->forgetInstance(PaymentGateway::class);
});

describe('the driver', function (): void {
    it('is the fake one in tests', function (): void {
        expect(resolve(PaymentGateway::class))->toBeInstanceOf(FakeGateway::class);
    });

    it('refuses the fake one in production, except for the public demo', function (): void {
        $this->app->detectEnvironment(fn (): string => 'production');

        expect(fn () => resolve(PaymentGateway::class))->toThrow(RuntimeException::class, 'Set MPESA_DRIVER=daraja');

        config()->set('demo.enabled', true);
        $this->app->forgetInstance(PaymentGateway::class);
        expect(resolve(DemoMode::class)->enabled())->toBeTrue()
            ->and(resolve(PaymentGateway::class))->toBeInstanceOf(FakeGateway::class);
    });

    it('refuses Daraja without a long callback secret', function (): void {
        config()->set(['services.mpesa.driver' => 'daraja', 'services.mpesa.callback_secret' => 'too-short']);

        expect(fn () => resolve(PaymentGateway::class))->toThrow(RuntimeException::class, 'at least 32 random characters');

        config()->set('services.mpesa.callback_secret', str_repeat('a', 32));
        $this->app->forgetInstance(PaymentGateway::class);
        expect(resolve(PaymentGateway::class))->toBeInstanceOf(DarajaGateway::class);
    });
});

describe('the paybill', function (): void {
    it('uses the group\'s own settings first, with the secrets encrypted at rest', function (): void {
        MpesaSetting::query()->create([
            'kind' => MpesaKind::Till, 'shortcode' => '7654321', 'till_number' => '1234567',
            'passkey' => 'group-passkey', 'consumer_key' => 'group-key', 'consumer_secret' => 'group-secret',
        ]);
        config()->set(['services.mpesa.shortcode' => '174379', 'services.mpesa.passkey' => 'p', 'services.mpesa.consumer_key' => 'k', 'services.mpesa.consumer_secret' => 's']);

        $account = resolve(MpesaAccounts::class)->forCurrentGroup();

        expect($account->kind)->toBe(MpesaKind::Till)
            ->and($account->partyB())->toBe('1234567')
            ->and($account->passkey)->toBe('group-passkey')
            ->and(DB::table('mpesa_settings')->value('passkey'))->not->toContain('group-passkey')
            ->and(MpesaSetting::query()->sole()->toArray())->not->toHaveKeys(['passkey', 'consumer_key', 'consumer_secret']);
    });

    it('falls back to the platform\'s test app in the sandbox only', function (): void {
        config()->set([
            'services.mpesa.driver' => 'daraja',
            'services.mpesa.shortcode' => '174379', 'services.mpesa.passkey' => 'p',
            'services.mpesa.consumer_key' => 'k', 'services.mpesa.consumer_secret' => 's',
        ]);

        expect(resolve(MpesaAccounts::class)->forCurrentGroup()->shortcode)->toBe('174379');

        config()->set('services.mpesa.env', 'production');
        expect(fn () => resolve(MpesaAccounts::class)->forCurrentGroup())
            ->toThrow(PaymentRefused::class, 'This group hasn\'t set up M-Pesa payments yet.');
    });

    it('gives the fake driver a placeholder that never reaches Safaricom', function (): void {
        expect(resolve(MpesaAccounts::class)->forCurrentGroup()->shortcode)->toBe('000000');
    });
});
