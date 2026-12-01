<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StatementRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            // PDF statements arrive with the PDF task; until then JSON is the only format.
            'format' => ['sometimes', 'in:json'],
        ];
    }

    public function from(string $timezone): CarbonImmutable
    {
        $from = $this->validated('from');

        return is_string($from) ? CarbonImmutable::parse($from, $timezone) : CarbonImmutable::now($timezone)->startOfYear();
    }

    public function to(string $timezone): CarbonImmutable
    {
        $to = $this->validated('to');

        return is_string($to) ? CarbonImmutable::parse($to, $timezone) : CarbonImmutable::now($timezone)->startOfDay();
    }
}
