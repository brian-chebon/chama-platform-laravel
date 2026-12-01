<?php

declare(strict_types=1);

use App\Domain\Identity\PhoneNumber;

it('reads Kenyan numbers the ways people write them', function (string $input): void {
    expect(PhoneNumber::tryParse($input)?->e164)->toBe('+254712345678');
})->with([
    '0712345678',
    '0712 345 678',
    '712345678',
    '254712345678',
    '+254712345678',
    '+254 712 345 678',
    '+254-712-345-678',
    '00254712345678',
    ' (0712) 345678 ',
]);

it('reads the 01 prefix', function (): void {
    expect(PhoneNumber::tryParse('0110 123 456')?->e164)->toBe('+254110123456');
});

it('reads other countries when written with their prefix', function (): void {
    expect(PhoneNumber::tryParse('+44 7700 900123')?->e164)->toBe('+447700900123');
});

it('refuses what is not a mobile number', function (string $input): void {
    expect(PhoneNumber::tryParse($input))->toBeNull();
})->with([
    '',
    'abc',
    '0712',
    '07123456789',
    '0212345678',
    '+254212345678',
    '+2547123456789',
    '+0123456789',
    '12345',
]);

it('masks a number for logs', function (): void {
    expect(PhoneNumber::parse('0712345678')->masked())->toBe('+2547•••••678');
});

it('throws when parsing something that is not a number', function (): void {
    PhoneNumber::parse('nope');
})->throws(InvalidArgumentException::class);
