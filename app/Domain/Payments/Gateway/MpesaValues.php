<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Reads the values Safaricom sends the same way everywhere: amounts as numbers or strings, times as YYYYMMDDHHmmss in
 * Nairobi time.
 */
final class MpesaValues
{
    /**
     * JSON numbers can arrive as 1500 or 1500.00, which PHP decodes as a float. M-Pesa amounts are whole shillings,
     * so formatting to two places loses nothing; no float maths is done.
     *
     * @throws InvalidArgumentException when $value is not an amount
     */
    public static function amount(mixed $value): Money
    {
        return match (true) {
            is_int($value) => Money::ofMinor($value * 100),
            is_float($value) => Money::parse(sprintf('%.2f', $value)),
            is_string($value) => Money::parse(trim($value)),
            default => throw new InvalidArgumentException('missing'),
        };
    }

    public static function time(mixed $value): ?CarbonImmutable
    {
        $text = is_int($value) || is_string($value) ? trim((string) $value) : '';

        if (preg_match('/^\d{14}$/', $text) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('YmdHis', $text, 'Africa/Nairobi') ?: null;
    }

    /**
     * A string field, trimmed and cut to $max characters; null when missing or empty.
     */
    public static function text(mixed $value, int $max): ?string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, $max);
    }
}
