<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Groups\Models\Membership;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Shared\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A loan application. Products and members are looked up inside the current group, so another group's IDs read as
 * unknown.
 */
final class StoreLoanRequest extends FormRequest
{
    private ?LoanProduct $product = null;

    /** @var array<string, Membership> */
    private array $members = [];

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'string', 'size:26'],
            'principal_minor' => ['required', 'integer', 'min:100', 'max:10000000000'],
            'purpose' => ['nullable', 'string', 'max:200'],
            'member_id' => ['sometimes', 'string', 'size:26'],
            'guarantors' => ['sometimes', 'array', 'max:10'],
            'guarantors.*.member_id' => ['required', 'string', 'size:26', 'distinct'],
            'guarantors.*.amount_minor' => ['required', 'integer', 'min:100'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->product = LoanProduct::query()->find($this->string('product_id')->toString());

            if ($this->product === null) {
                $validator->errors()->add('product_id', __('No such loan product in this group.'));
            }

            $ids = array_filter([
                $this->input('member_id'),
                ...array_column((array) $this->input('guarantors', []), 'member_id'),
            ], is_string(...));

            $this->members = Membership::query()->with('user')->whereKey($ids)->get()->keyBy('id')->all();

            if ($this->filled('member_id') && ! isset($this->members[$this->string('member_id')->toString()])) {
                $validator->errors()->add('member_id', __('No such member in this group.'));
            }

            foreach ((array) $this->input('guarantors', []) as $i => $pledge) {
                if (! isset($this->members[$pledge['member_id']])) {
                    $validator->errors()->add("guarantors.{$i}.member_id", __('No such member in this group.'));
                }
            }
        }];
    }

    /**
     * For the API docs (Scribe).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'product_id' => ['description' => 'The loan product.', 'example' => '01je6q4m2z0000000000000040'],
            'principal_minor' => ['description' => 'The amount to borrow, in cents.', 'example' => 3000000],
            'purpose' => ['description' => 'What the money is for, for the officials deciding.', 'example' => 'A dairy cow'],
            'member_id' => ['description' => 'Officials only: apply for this member. Defaults to you.', 'example' => 'No-example'],
            'guarantors' => ['description' => 'The members asked to guarantee it; each answers in the app.', 'example' => [['member_id' => '01je6q4m2z0000000000000016', 'amount_minor' => 1000000]]],
            'guarantors.*.member_id' => ['description' => 'A member of this group, not the borrower.', 'example' => '01je6q4m2z0000000000000016'],
            'guarantors.*.amount_minor' => ['description' => 'Their pledge, in cents. It locks that much of their savings while the loan is open.', 'example' => 1000000],
        ];
    }

    public function product(): LoanProduct
    {
        return $this->product ?? LoanProduct::query()->findOrFail($this->string('product_id')->toString());
    }

    public function principal(): Money
    {
        return Money::ofMinor($this->integer('principal_minor'));
    }

    public function borrowerId(): ?string
    {
        return $this->filled('member_id') ? $this->string('member_id')->toString() : null;
    }

    public function borrower(): ?Membership
    {
        $id = $this->borrowerId();

        return $id === null ? null : $this->members[$id];
    }

    /**
     * @return list<array{member: Membership, amount: Money}>
     */
    public function guarantors(): array
    {
        return array_values(array_map(fn (array $pledge): array => [
            'member' => $this->members[$pledge['member_id']],
            'amount' => Money::ofMinor((int) $pledge['amount_minor']),
        ], (array) $this->input('guarantors', [])));
    }
}
