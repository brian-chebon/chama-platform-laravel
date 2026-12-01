<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;
use OverflowException;
use Stringable;

/**
 * An amount of Kenyan shillings, held as integer cents.
 *
 * Money never touches a float. Maths that can produce fractions of a cent (rates, multipliers) runs on BigDecimal and
 * rounds to cents with HALF_UP, as SPEC §5 requires.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    public const string CURRENCY = 'KES';

    private function __construct(public int $minor) {}

    public static function ofMinor(int $minor): self
    {
        return new self($minor);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Parses a shilling amount such as "1234.5", "1,234.50" or "KES 1,234.50".
     *
     * More than two decimal places is an error, not a silent rounding.
     */
    public static function parse(string $amount): self
    {
        $clean = str_replace([',', ' ', self::CURRENCY], '', trim($amount));

        if ($clean === '' || preg_match('/^-?\d+(\.\d+)?$/', $clean) !== 1) {
            throw new InvalidArgumentException("Not a shilling amount: \"{$amount}\".");
        }

        try {
            $cents = BigDecimal::of($clean)->toScale(2)->getUnscaledValue();
        } catch (MathException) {
            throw new InvalidArgumentException("\"{$amount}\" has more than two decimal places.");
        }

        return new self(self::toInt($cents));
    }

    /**
     * Multiplies by any exact factor, rounding the result to cents HALF_UP.
     */
    public function multipliedBy(BigNumber|int|string $factor): self
    {
        $result = BigDecimal::of($this->minor)->multipliedBy($factor)->toScale(0, RoundingMode::HalfUp);

        return new self(self::toInt($result));
    }

    /**
     * Applies a rate in basis points (1000 bp = 10.00%), rounding HALF_UP.
     */
    public function basisPoints(int $bp): self
    {
        $result = BigDecimal::of($this->minor)->multipliedBy($bp)->dividedBy(10_000, 0, RoundingMode::HalfUp);

        return new self(self::toInt($result));
    }

    /**
     * Splits into $parts amounts: each gets the floor of an even share and the last absorbs the remainder.
     *
     * This is the rule the loan schedules use (SPEC §7), so every implementation produces the same rows.
     *
     * @return list<self>
     */
    public function splitEvenly(int $parts): array
    {
        if ($parts < 1) {
            throw new InvalidArgumentException('Cannot split into fewer than one part.');
        }

        if ($this->minor < 0) {
            throw new InvalidArgumentException('Cannot split a negative amount.');
        }

        $share = intdiv($this->minor, $parts);
        $result = array_fill(0, $parts - 1, new self($share));
        $result[] = new self($this->minor - $share * ($parts - 1));

        return $result;
    }

    public function plus(self $other): self
    {
        return new self(self::toInt(BigDecimal::of($this->minor)->plus($other->minor)));
    }

    public function minus(self $other): self
    {
        return new self(self::toInt(BigDecimal::of($this->minor)->minus($other->minor)));
    }

    public function negated(): self
    {
        return $this->multipliedBy(-1);
    }

    public function abs(): self
    {
        return $this->minor < 0 ? $this->negated() : $this;
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isPositive(): bool
    {
        return $this->minor > 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    public function equals(self $other): bool
    {
        return $this->minor === $other->minor;
    }

    public function compareTo(self $other): int
    {
        return $this->minor <=> $other->minor;
    }

    public function greaterThan(self $other): bool
    {
        return $this->minor > $other->minor;
    }

    public function lessThan(self $other): bool
    {
        return $this->minor < $other->minor;
    }

    public static function min(self $a, self $b): self
    {
        return $a->minor <= $b->minor ? $a : $b;
    }

    /**
     * "1234.50": no currency and no grouping, for CSV exports and form values.
     */
    public function toDecimalString(): string
    {
        return (string) BigDecimal::ofUnscaledValue($this->minor, 2);
    }

    /**
     * "KES 1,234.50", or "-KES 1,234.50". Kiswahili uses the same numerals (SPEC §5).
     */
    public function format(): string
    {
        $absolute = abs(intdiv($this->minor, 100));
        $cents = abs($this->minor % 100);
        $sign = $this->minor < 0 ? '-' : '';

        return sprintf('%s%s %s.%02d', $sign, self::CURRENCY, number_format($absolute), $cents);
    }

    /**
     * @return array{minor: int, currency: string, formatted: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'minor' => $this->minor,
            'currency' => self::CURRENCY,
            'formatted' => $this->format(),
        ];
    }

    public function __toString(): string
    {
        return $this->format();
    }

    private static function toInt(BigNumber $value): int
    {
        try {
            return $value->toInt();
        } catch (MathException $e) {
            throw new OverflowException('Amount is outside the 64-bit range.', previous: $e);
        }
    }
}
