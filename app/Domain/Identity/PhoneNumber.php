<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use InvalidArgumentException;
use Stringable;

/**
 * A phone number in E.164 (SPEC §3), the form users.phone stores.
 *
 * Kenyan numbers are accepted the ways people write them: "0712 345 678", "712345678", "254712345678" and
 * "+254 712 345 678" all become "+254712345678". Other countries must be written with their + prefix (or 00).
 */
final readonly class PhoneNumber implements Stringable
{
    private const string KENYA = '254';

    private function __construct(public string $e164) {}

    public static function parse(string $input): self
    {
        return self::tryParse($input) ?? throw new InvalidArgumentException('Not a phone number.');
    }

    public static function tryParse(string $input): ?self
    {
        $value = preg_replace('/[\s().\-]/', '', trim($input)) ?? '';

        if (str_starts_with($value, '00')) {
            $value = '+'.substr($value, 2);
        }

        $international = match (true) {
            str_starts_with($value, '+') => substr($value, 1),
            preg_match('/^0[17]\d{8}$/', $value) === 1 => self::KENYA.substr($value, 1),
            preg_match('/^[17]\d{8}$/', $value) === 1 => self::KENYA.$value,
            preg_match('/^254[17]\d{8}$/', $value) === 1 => $value,
            default => null,
        };

        if ($international === null || preg_match('/^[1-9]\d{7,14}$/', $international) !== 1) {
            return null;
        }

        // Kenyan mobile numbers are 254 + 9 digits starting with 7 or 1 (Safaricom, Airtel, Telkom).
        if (str_starts_with($international, self::KENYA) && preg_match('/^254[17]\d{8}$/', $international) !== 1) {
            return null;
        }

        return new self('+'.$international);
    }

    /**
     * "+2547•••••678": enough for a person to recognise their own number, for logs and support screens.
     */
    public function masked(): string
    {
        return substr($this->e164, 0, 5).str_repeat('•', max(strlen($this->e164) - 8, 0)).substr($this->e164, -3);
    }

    public function equals(self $other): bool
    {
        return $this->e164 === $other->e164;
    }

    public function __toString(): string
    {
        return $this->e164;
    }
}
