<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Shared\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class LoanQuoteRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'principal_minor' => ['required', 'integer', 'min:100', 'max:10000000000'],
        ];
    }

    /**
     * For the API docs (Scribe).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'principal_minor' => ['description' => 'The amount to borrow, in cents.', 'example' => 3000000],
        ];
    }

    public function principal(): Money
    {
        return Money::ofMinor($this->integer('principal_minor'));
    }
}
