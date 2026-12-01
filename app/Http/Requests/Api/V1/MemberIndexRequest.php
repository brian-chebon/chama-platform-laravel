<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Groups\Enums\MembershipStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET groups/{group}/members filters. Like ContributionIndexRequest, a bad value is a 422 rather than ignored.
 */
final class MemberIndexRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(MembershipStatus::class)],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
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
            'status' => ['description' => 'Only members in this status: `invited`, `active`, `suspended` or `exited`.', 'example' => 'invited'],
            'per_page' => ['description' => 'Page size, 1 to 100. Default 50.', 'example' => 50],
        ];
    }

    public function status(): ?MembershipStatus
    {
        return $this->enum('status', MembershipStatus::class);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 50);
    }
}
