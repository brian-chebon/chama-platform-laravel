<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreMeetingRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'scheduled_at' => ['required', 'date'],
            'location' => ['nullable', 'string', 'max:120'],
            'agenda' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function scheduledAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('scheduled_at')->toString());
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'title' => ['description' => 'What the meeting is.', 'example' => 'December meeting'],
            'scheduled_at' => ['description' => 'When it starts, ISO 8601 with an offset.', 'example' => '2026-04-25T14:00:00+03:00'],
            'location' => ['description' => 'Where.', 'example' => 'Chairperson\'s home, Kisumu'],
            'agenda' => ['description' => 'The agenda, as text.', 'example' => "1. Contributions\n2. Loans\n3. AOB"],
        ];
    }
}
