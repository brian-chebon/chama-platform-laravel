<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Groups\Tenancy\CurrentGroup;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The period of a member statement. Both ends are optional:
 *
 * - `to` defaults to today, in the group's timezone;
 * - `from` defaults to 1 January of the year `to` falls in, so `?to=2025-06-30` alone is the first half of 2025.
 *
 * The period is checked after the defaults are filled in, so a lone `from` after today is refused instead of
 * producing an empty statement.
 */
final class StatementRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'format' => ['sometimes', 'in:json,pdf'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $timezone = resolve(CurrentGroup::class)->get()->timezone;
                [$from, $to] = $this->resolvePeriod($timezone, $this->input('from'), $this->input('to'));

                if ($from->greaterThan($to)) {
                    $validator->errors()->add('to', 'The statement must end on or after the day it starts.');
                }
            },
        ];
    }

    public function wantsPdf(): bool
    {
        return $this->validated('format') === 'pdf';
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public function period(string $timezone): array
    {
        return $this->resolvePeriod($timezone, $this->validated('from'), $this->validated('to'));
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function resolvePeriod(string $timezone, mixed $from, mixed $to): array
    {
        $end = is_string($to) ? CarbonImmutable::parse($to, $timezone) : CarbonImmutable::now($timezone)->startOfDay();
        $start = is_string($from) ? CarbonImmutable::parse($from, $timezone) : $end->startOfYear();

        return [$start, $end];
    }

    /**
     * Query parameters, as the API docs say about each parameter (Scribe reads this; validation uses rules()).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function queryParameters(): array
    {
        return [
            'from' => ['description' => 'First day, as YYYY-MM-DD. Defaults to 1 January of the year `to` falls in.', 'example' => '2026-01-01'],
            'to' => ['description' => 'Last day, as YYYY-MM-DD, on or after `from`. Defaults to today in the group\'s timezone.', 'example' => '2026-06-30'],
            'format' => ['description' => '`json` (the default) or `pdf`, a printable statement in the signed-in person\'s language.', 'example' => 'json'],
        ];
    }
}
