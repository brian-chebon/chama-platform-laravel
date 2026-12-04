<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Loans\Enums\LoanStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class LoanIndexRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(LoanStatus::class)],
            'member' => ['sometimes', 'string', 'size:26'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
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
            'status' => ['description' => 'Only loans in this state: `draft`, `submitted`, `approved`, `active`, `repaid`, `rejected`, `cancelled`, `defaulted` or `written_off`. Officials use `submitted` for their approvals inbox.', 'example' => 'active'],
            'member' => ['description' => 'Officials only: one member\'s loans (a membership ID).', 'example' => 'No-example'],
            'per_page' => ['description' => 'Page size. Default 25.', 'example' => 25],
        ];
    }
}
