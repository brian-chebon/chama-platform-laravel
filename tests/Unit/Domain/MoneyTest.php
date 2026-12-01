<?php

use App\Domain\Shared\Money;

it('parses shilling amounts into cents', function (string $input, int $minor): void {
    expect(Money::parse($input)->minor)->toBe($minor);
})->with([
    ['1234.50', 123450],
    ['1,234.5', 123450],
    ['KES 1,234.50', 123450],
    ['0.05', 5],
    ['-20', -2000],
    ['  7 ', 700],
]);

it('refuses more than two decimal places instead of rounding', function (): void {
    Money::parse('10.005');
})->throws(InvalidArgumentException::class, 'more than two decimal places');

it('refuses text that is not an amount', function (string $input): void {
    Money::parse($input);
})->with(['', 'abc', '1.2.3', '12e3', '--5'])->throws(InvalidArgumentException::class);

it('formats as KES with grouping', function (int $minor, string $formatted): void {
    expect(Money::ofMinor($minor)->format())->toBe($formatted);
})->with([
    [0, 'KES 0.00'],
    [5, 'KES 0.05'],
    [123450, 'KES 1,234.50'],
    [100000000, 'KES 1,000,000.00'],
    [-50, '-KES 0.50'],
    [-123456, '-KES 1,234.56'],
]);

it('gives a plain decimal string for exports', function (): void {
    expect(Money::ofMinor(123450)->toDecimalString())->toBe('1234.50')
        ->and(Money::ofMinor(-5)->toDecimalString())->toBe('-0.05');
});

it('applies basis points with HALF_UP rounding', function (int $minor, int $bp, int $expected): void {
    expect(Money::ofMinor($minor)->basisPoints($bp)->minor)->toBe($expected);
})->with([
    'exact' => [100000, 1000, 10000],
    'half rounds up' => [12345, 1000, 1235],
    'below half rounds down' => [12344, 1000, 1234],
    'negative half rounds away from zero' => [-12345, 1000, -1235],
    'zero rate' => [99999, 0, 0],
]);

it('multiplies by exact factors with HALF_UP rounding', function (): void {
    expect(Money::ofMinor(333)->multipliedBy('0.5')->minor)->toBe(167)
        ->and(Money::ofMinor(-333)->multipliedBy('0.5')->minor)->toBe(-167)
        ->and(Money::ofMinor(1000)->multipliedBy(3)->minor)->toBe(3000);
});

it('splits evenly with the last part taking the remainder', function (): void {
    $parts = Money::ofMinor(1000)->splitEvenly(3);

    expect(array_map(fn (Money $m): int => $m->minor, $parts))->toBe([333, 333, 334]);
});

it('splits into a single part unchanged', function (): void {
    expect(Money::ofMinor(1001)->splitEvenly(1)[0]->minor)->toBe(1001);
});

it('refuses to split negative amounts or into zero parts', function (): void {
    expect(fn (): array => Money::ofMinor(-1)->splitEvenly(2))->toThrow(InvalidArgumentException::class)
        ->and(fn (): array => Money::ofMinor(10)->splitEvenly(0))->toThrow(InvalidArgumentException::class);
});

it('adds, subtracts and compares', function (): void {
    $a = Money::ofMinor(500);
    $b = Money::ofMinor(200);

    expect($a->plus($b)->minor)->toBe(700)
        ->and($a->minus($b)->minor)->toBe(300)
        ->and($b->minus($a)->isNegative())->toBeTrue()
        ->and($a->greaterThan($b))->toBeTrue()
        ->and($a->compareTo($b))->toBe(1)
        ->and(Money::min($a, $b)->minor)->toBe(200)
        ->and($b->minus($a)->abs()->minor)->toBe(300)
        ->and(Money::zero()->isZero())->toBeTrue();
});

it('throws instead of overflowing to a float', function (): void {
    Money::ofMinor(PHP_INT_MAX)->plus(Money::ofMinor(1));
})->throws(OverflowException::class);

it('serialises to JSON with cents and a display string', function (): void {
    expect(json_encode(Money::ofMinor(123450)))
        ->toBe('{"minor":123450,"currency":"KES","formatted":"KES 1,234.50"}');
});
