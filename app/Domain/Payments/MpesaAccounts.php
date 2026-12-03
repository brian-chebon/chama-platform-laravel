<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Payments\Enums\MpesaKind;
use App\Domain\Payments\Exceptions\PaymentRefused;
use App\Domain\Payments\Gateway\MpesaAccount;
use App\Domain\Payments\Models\MpesaSetting;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Which paybill or till the current group collects into.
 *
 * 1. The group's own settings (mpesa_settings), always first.
 * 2. Otherwise, in the Daraja sandbox only, the platform's test credentials from .env (MPESA_*). In production a
 *    shared fallback would send a group's money to someone else's paybill, so there is none.
 * 3. Otherwise, with the fake driver, a placeholder that never reaches Safaricom.
 */
final readonly class MpesaAccounts
{
    public function __construct(private Config $config) {}

    public function forCurrentGroup(): MpesaAccount
    {
        $setting = MpesaSetting::query()->first();

        if ($setting instanceof MpesaSetting) {
            return new MpesaAccount(
                $setting->kind,
                $setting->shortcode,
                $setting->passkey,
                $setting->consumer_key,
                $setting->consumer_secret,
                $setting->till_number,
            );
        }

        $platform = [
            'shortcode' => $this->config->get('services.mpesa.shortcode'),
            'passkey' => $this->config->get('services.mpesa.passkey'),
            'key' => $this->config->get('services.mpesa.consumer_key'),
            'secret' => $this->config->get('services.mpesa.consumer_secret'),
        ];
        $complete = array_filter($platform, fn (mixed $value): bool => is_string($value) && $value !== '') === $platform;

        if ($complete && $this->config->get('services.mpesa.env') === 'sandbox') {
            /** @var array{shortcode: string, passkey: string, key: string, secret: string} $platform */
            return new MpesaAccount(MpesaKind::Paybill, $platform['shortcode'], $platform['passkey'], $platform['key'], $platform['secret']);
        }

        if ($this->config->get('services.mpesa.driver') === 'fake') {
            return new MpesaAccount(MpesaKind::Paybill, '000000', 'fake-passkey', 'fake-key', 'fake-secret');
        }

        throw PaymentRefused::notSetUp();
    }
}
