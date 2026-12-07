<?php

declare(strict_types=1);

namespace App\Http\Requests\Web;

use App\Domain\Shared\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The loan pages' forms: amounts typed in shillings ("1,500" or "KES 1500.50"), and whatever else a step needs.
 */
final class LoanFormRequest extends FormRequest
{
    public const string AMOUNT = 'regex:/^\s*(KES\s*)?\d{1,3}(,?\d{3})*(\.\d{1,2})?\s*$/i';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return match ($this->route()?->getName()) {
            'groups.loans.store' => [
                'product_id' => ['required', 'string', 'size:26'],
                'member_id' => ['nullable', 'string', 'size:26'],
                'amount' => ['required', 'string', 'max:20', self::AMOUNT],
                'purpose' => ['nullable', 'string', 'max:200'],
                'guarantors' => ['sometimes', 'array', 'max:5'],
                'guarantors.*.member_id' => ['nullable', 'string', 'size:26', 'distinct'],
                'guarantors.*.amount' => ['nullable', 'required_with:guarantors.*.member_id', 'string', 'max:20', self::AMOUNT],
            ],
            'groups.loans.guarantee', 'groups.loans.decision', 'groups.loans.write-off.decision' => [
                'approve' => ['required', 'boolean'],
                'note' => ['nullable', 'string', 'max:255'],
            ],
            'groups.loans.recommend' => ['reason' => ['required', 'string', 'max:255']],
            'groups.loans.write-off.store' => [
                'reason' => ['required', 'string', 'max:255'],
                'from_guarantors' => ['sometimes', 'boolean'],
            ],
            'groups.loans.disburse' => [
                'method' => ['required', 'in:cash,mpesa'],
                'disbursed_on' => ['required', 'date_format:Y-m-d'],
            ],
            'groups.loans.repayments.store' => [
                'amount' => ['required', 'string', 'max:20', self::AMOUNT],
                'method' => ['required', 'in:cash,mpesa'],
                'received_on' => ['required', 'date_format:Y-m-d'],
            ],
            default => [],
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $message = __('Enter an amount in shillings, such as 1,500 or 1500.50.');

        return ['amount.regex' => $message, 'guarantors.*.amount.regex' => $message];
    }

    public function money(string $key = 'amount'): Money
    {
        return Money::parse(mb_strtoupper(trim((string) $this->input($key))));
    }
}
