<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ContributionIndexRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'member' => ['sometimes', 'string', 'size:26'],
            'schedule' => ['sometimes', 'string', 'size:26'],
            'status' => ['sometimes', 'in:counted,voided'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 25);
    }

    /**
     * Query parameters, as the API docs say about each parameter (Scribe reads this; validation uses rules()).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function queryParameters(): array
    {
        return [
            'member' => ['description' => 'Officials only: one member\'s contributions (a membership ID). Ignored for ordinary members, who always see their own.', 'example' => '01je6q4nb8c2m4w6y0qj7s1vde'],
            'schedule' => ['description' => 'Only this contribution schedule (its ID).', 'example' => '01je6q4r5t7v9x1z3b5d7f9h1k'],
            'status' => ['description' => '`counted` for live contributions, `voided` for cancelled ones. Both when left out.', 'example' => 'counted'],
            'per_page' => ['description' => 'Page size. Default 25.', 'example' => 25],
        ];
    }
}
