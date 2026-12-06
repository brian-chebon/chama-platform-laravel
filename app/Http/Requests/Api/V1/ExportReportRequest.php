<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Reports\Enums\ExportFormat;
use App\Domain\Reports\Enums\ReportKind;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A statement to export as a file in the background (SPEC §19): which one, as what, and its dates in the group's
 * calendar, with the same defaults as the reports.
 */
final class ExportReportRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'report' => ['required', Rule::enum(ReportKind::class)],
            'format' => ['required', Rule::enum(ExportFormat::class)],
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'report' => ['description' => '`trial-balance`, `income-statement` or `balance-sheet`.', 'example' => 'balance-sheet'],
            'format' => ['description' => '`xlsx` (amounts as numbers) or `pdf`.', 'example' => 'xlsx'],
            'as_of' => ['description' => 'Balances at the end of this day (trial balance, balance sheet). Default today.', 'example' => '2026-04-10'],
            'from' => ['description' => 'Income statement: the first day. Default 1 January of `to`\'s year.', 'example' => '2026-01-01'],
            'to' => ['description' => 'Income statement: the last day. Default today.', 'example' => '2026-04-10'],
        ];
    }

    public function report(): ReportKind
    {
        return ReportKind::from($this->string('report')->value());
    }

    public function exportFormat(): ExportFormat
    {
        return ExportFormat::from($this->string('format')->value());
    }

    public function asOf(): CarbonImmutable
    {
        return $this->day('as_of') ?? $this->today();
    }

    public function to(): CarbonImmutable
    {
        return $this->day('to') ?? $this->today();
    }

    public function from(): CarbonImmutable
    {
        return $this->day('from') ?? $this->to()->startOfYear();
    }

    private function day(string $key): ?CarbonImmutable
    {
        $value = $this->validated($key);

        return is_string($value) ? CarbonImmutable::parse($value, $this->timezone()) : null;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfDay();
    }

    private function timezone(): string
    {
        return resolve(CurrentGroup::class)->get()->timezone;
    }
}
