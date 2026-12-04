<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A yes or no with an optional note: a guarantor answering, or the second official deciding.
 */
final class LoanDecisionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'approve' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'approve' => ['description' => '`true` to accept or approve, `false` to decline or reject.', 'example' => true],
            'note' => ['description' => 'Why, for the record (deciding officials only).', 'example' => 'No-example'],
        ];
    }

    public function approves(): bool
    {
        return $this->boolean('approve');
    }
}
