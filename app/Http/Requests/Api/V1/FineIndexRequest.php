<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Fines\Enums\FineStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FineIndexRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(FineStatus::class)],
            'member' => ['sometimes', 'string', 'size:26'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }

    public function status(): ?FineStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? FineStatus::from($status) : null;
    }

    public function member(): ?string
    {
        $member = $this->validated('member');

        return is_string($member) ? $member : null;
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
            'status' => ['description' => '`outstanding`, `paid` or `waived`.', 'example' => 'outstanding'],
            'member' => ['description' => 'Officials only: one member\'s fines (a membership ID).', 'example' => 'No-example'],
            'per_page' => ['description' => 'Page size. Default 25.', 'example' => 25],
        ];
    }
}
