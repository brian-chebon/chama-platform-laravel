<?php

declare(strict_types=1);

namespace App\Rules;

use App\Domain\Identity\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A phone number PhoneNumber can read: a Kenyan mobile in any common form, or any number with its + prefix.
 */
final class ValidPhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PhoneNumber::tryParse($value) instanceof PhoneNumber) {
            $fail('The :attribute must be a phone number, such as 0712 345 678 or +254 712 345 678.');
        }
    }
}
