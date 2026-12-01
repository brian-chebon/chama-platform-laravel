<?php

declare(strict_types=1);

namespace App\Http\Requests\Web;

use App\Domain\Shared\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The treasurer's "record cash" form. The idempotency key is made when the page renders, so a double submit records
 * the payment once.
 */
final class RecordCashRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'member_id' => ['required', 'string', 'size:26'],
            'schedule_id' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'string', 'max:20', 'regex:/^\s*(KES\s*)?\d{1,3}(,?\d{3})*(\.\d{1,2})?\s*$/i'],
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'idempotency_key' => ['required', 'string', 'size:26'],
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

    /**
     * The validation accepts "kes 500" as well as "KES 500"; Money::parse knows only the upper-case prefix.
     */
    public function amount(): Money
    {
        return Money::parse(mb_strtoupper($this->string('amount')->trim()->toString()));
    }
}
