<?php

declare(strict_types=1);

namespace App\Http\Requests\Web;

use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Shared\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * A loan product as officials type it: percentages and multiples as people say them ("1.5" % a month, "3" ×), turned
 * into basis points here. The domain checks the ranges.
 */
final class SaveLoanProductRequest extends FormRequest
{
    /**
     * Only the chairperson and treasurer, checked before the fields so others get a 403, not field errors.
     */
    public function authorize(): bool
    {
        return Gate::allows('create', LoanProduct::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $percent = ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'];

        return [
            'name' => ['required', 'string', 'max:80'],
            'interest_method' => ['required', Rule::enum(InterestMethod::class)],
            'rate_percent' => $percent,
            'term_months' => ['required', 'integer'],
            'savings_multiple' => ['required', 'numeric', 'min:0.01', 'max:10', 'decimal:0,2'],
            'fee_type' => ['required', 'in:none,fixed,percent'],
            'fee_amount' => ['nullable', 'required_if:fee_type,fixed', 'string', 'max:20', LoanFormRequest::AMOUNT],
            'fee_percent' => ['nullable', 'required_if:fee_type,percent', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'penalty_percent' => $percent,
            'grace_days' => ['required', 'integer'],
            'guarantors_required' => ['required', 'integer'],
            'min_membership_months' => ['required', 'integer'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{name: string, interest_method: InterestMethod, rate_bp: int, term_months: int, savings_multiple_bp: int, fee_minor: Money|null, fee_bp: int|null, penalty_bp: int, grace_days: int, guarantors_required: int, min_membership_months: int, active: bool}
     */
    public function terms(): array
    {
        $bp = fn (string $key): int => (int) round((float) $this->input($key) * 100);

        return [
            'name' => $this->string('name')->toString(),
            'interest_method' => InterestMethod::from($this->string('interest_method')->toString()),
            'rate_bp' => $bp('rate_percent'),
            'term_months' => $this->integer('term_months'),
            'savings_multiple_bp' => (int) round((float) $this->input('savings_multiple') * 10_000),
            'fee_minor' => $this->input('fee_type') === 'fixed' ? Money::parse(mb_strtoupper(trim((string) $this->input('fee_amount')))) : null,
            'fee_bp' => $this->input('fee_type') === 'percent' ? $bp('fee_percent') : null,
            'penalty_bp' => $bp('penalty_percent'),
            'grace_days' => $this->integer('grace_days'),
            'guarantors_required' => $this->integer('guarantors_required'),
            'min_membership_months' => $this->integer('min_membership_months'),
            'active' => $this->boolean('active', true),
        ];
    }
}
