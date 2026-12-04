<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Payments\Exceptions\PaymentRefused;
use App\Domain\Payments\Gateway\GatewayRefused;
use App\Domain\Payments\Gateway\GatewayUnavailable;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\MpesaAccounts;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Registers the current group's C2B validation and confirmation URLs with Safaricom (SPEC §10).
 *
 * Daraja refuses URLs that contain certain words in any case, and production URLs must be HTTPS. The secret path
 * segment is random, so it can contain "exe" or "cmd" by chance: this checks first and says which word to avoid,
 * rather than letting Safaricom answer with a vague error. In production the call works once; changing the URLs
 * means deleting them on the Daraja portal first.
 */
final readonly class RegisterC2bUrls
{
    /** Daraja's documented list, matched case-insensitively; "exe" also covers "exec". */
    private const array FORBIDDEN = ['m-pesa', 'mpesa', 'safaricom', 'exe', 'cmd', 'sql', 'query'];

    public function __construct(private PaymentGateway $gateway, private MpesaAccounts $accounts, private Config $config) {}

    /**
     * @return array{confirmation: string, validation: string, shortcode: string}
     *
     * @throws PaymentRefused
     * @throws GatewayRefused
     * @throws GatewayUnavailable
     */
    public function handle(): array
    {
        $account = $this->accounts->forCurrentGroup();
        $urls = [
            'confirmation' => $this->url('webhooks.c2b.confirmation'),
            'validation' => $this->url('webhooks.c2b.validation'),
        ];

        foreach ($urls as $url) {
            foreach (self::FORBIDDEN as $word) {
                if (str_contains(strtolower($url), $word)) {
                    throw PaymentRefused::urlRefusedByDaraja($word);
                }
            }

            if ($this->config->get('services.mpesa.env') === 'production' && ! str_starts_with($url, 'https://')) {
                throw PaymentRefused::urlNotHttps();
            }
        }

        $this->gateway->registerC2bUrls($account, $urls['confirmation'], $urls['validation']);

        return [...$urls, 'shortcode' => $account->shortcode];
    }

    private function url(string $route): string
    {
        $base = $this->config->get('services.mpesa.callback_base_url');
        $base = is_string($base) && $base !== '' ? $base : $this->config->string('app.url');

        return rtrim($base, '/').route($route, ['secret' => $this->config->string('services.mpesa.callback_secret')], absolute: false);
    }
}
