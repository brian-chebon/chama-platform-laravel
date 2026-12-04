<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Loans\Models\LoanProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoanProduct
 */
final class LoanProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'interest_method' => $this->interest_method->value,
            'rate_bp' => $this->rate_bp,
            'term_months' => $this->term_months,
            'savings_multiple_bp' => $this->savings_multiple_bp,
            'fee' => ['amount' => $this->fee_minor, 'rate_bp' => $this->fee_bp],
            'penalty_bp' => $this->penalty_bp,
            'grace_days' => $this->grace_days,
            'guarantors_required' => $this->guarantors_required,
            'min_membership_months' => $this->min_membership_months,
            'active' => $this->active,
        ];
    }
}
