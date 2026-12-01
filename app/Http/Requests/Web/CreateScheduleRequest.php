<?php

declare(strict_types=1);

namespace App\Http\Requests\Web;

use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new contribution schedule from the web (SPEC §6). The purpose picks the account the money is credited to.
 */
final class CreateScheduleRequest extends FormRequest
{
    public const array PURPOSES = [
        'savings' => AccountCode::MemberSavings,
        'merry_go_round' => AccountCode::MerryGoRoundPot,
        'welfare' => AccountCode::WelfareFund,
    ];

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'amount' => ['required', 'string', 'max:20', 'regex:/^\s*(KES\s*)?\d{1,3}(,?\d{3})*(\.\d{1,2})?\s*$/i'],
            'frequency' => ['required', Rule::enum(Frequency::class)],
            'due_day' => [Rule::requiredIf(fn (): bool => $this->input('frequency') !== Frequency::PerMeeting->value), 'nullable', 'integer', 'between:1,31'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'purpose' => ['required', Rule::in(array_keys(self::PURPOSES))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => __('Enter an amount in shillings, such as 1,500 or 1500.50.'),
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    public function amount(): Money
    {
        return Money::parse(mb_strtoupper($this->string('amount')->trim()->toString()));
    }

    public function frequency(): Frequency
    {
        return $this->enum('frequency', Frequency::class) ?? Frequency::Monthly;
    }

    public function dueDay(): ?int
    {
        return $this->filled('due_day') ? $this->integer('due_day') : null;
    }

    public function startsOn(string $timezone): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('starts_on')->toString(), $timezone);
    }

    public function account(): AccountCode
    {
        return self::PURPOSES[$this->string('purpose')->toString()] ?? AccountCode::MemberSavings;
    }
}
