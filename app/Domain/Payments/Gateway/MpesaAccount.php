<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use App\Domain\Payments\Enums\MpesaKind;
use SensitiveParameter;

/**
 * The paybill or till a prompt collects into, with the Daraja app that may use it.
 */
final readonly class MpesaAccount
{
    public function __construct(
        public MpesaKind $kind,
        public string $shortcode,
        #[SensitiveParameter] public string $passkey,
        #[SensitiveParameter] public string $consumerKey,
        #[SensitiveParameter] public string $consumerSecret,
        public ?string $tillNumber = null,
    ) {}

    /** Who receives the money: the till for Buy Goods, the paybill itself otherwise. */
    public function partyB(): string
    {
        return $this->kind === MpesaKind::Till ? ($this->tillNumber ?? $this->shortcode) : $this->shortcode;
    }

    /** Separates the cached OAuth tokens of different Daraja apps without putting the key in the cache key. */
    public function tokenCacheKey(): string
    {
        return 'mpesa:token:'.hash('sha256', $this->consumerKey);
    }
}
