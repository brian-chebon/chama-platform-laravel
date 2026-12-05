<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Meetings\Actions\SaveMinutes;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SaveMinutesRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:65000'],
            'resolutions' => ['nullable', 'array', 'max:'.SaveMinutes::MAX_RESOLUTIONS],
            'resolutions.*' => ['string', 'max:1000'],
        ];
    }

    /**
     * @return list<string>
     */
    public function resolutions(): array
    {
        return $this->validated('resolutions') ?? [];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'body' => ['description' => 'The minutes, as text.', 'example' => "Present: 12 of 15.\nContributions for April were received."],
            'resolutions' => ['description' => 'What the meeting resolved, one entry each.', 'example' => ['Raise the monthly contribution to KES 1,500 from June.']],
            'resolutions.*' => ['description' => 'One resolution.', 'example' => 'No-example'],
        ];
    }
}
