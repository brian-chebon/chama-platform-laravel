<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SyncPullRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cursor' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,18}$/'],
            'limit' => ['sometimes', 'integer', 'between:1,500'],
        ];
    }

    /**
     * For the API docs (Scribe).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function queryParameters(): array
    {
        return [
            'cursor' => ['description' => 'The `next_cursor` from the last pull. Leave it out for a first, full pull.', 'example' => 'No-example'],
            'limit' => ['description' => 'Log entries to read, 1 to 500. Default 200.', 'example' => 200],
        ];
    }

    public function cursor(): ?int
    {
        $cursor = $this->validated('cursor');

        return is_string($cursor) ? (int) $cursor : null;
    }

    public function limit(): int
    {
        return (int) ($this->validated('limit') ?? 200);
    }
}
