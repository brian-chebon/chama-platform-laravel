<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class MeetingIndexRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'when' => ['sometimes', 'in:upcoming,past'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }

    public function period(): ?string
    {
        $when = $this->validated('when');

        return is_string($when) ? $when : null;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 25);
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function queryParameters(): array
    {
        return [
            'when' => ['description' => '`upcoming` (scheduled, soonest first) or `past` (newest first). Leave it out for all, newest first.', 'example' => 'upcoming'],
            'per_page' => ['description' => 'Page size. Default 25.', 'example' => 25],
        ];
    }
}
