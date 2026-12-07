<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Payments\Models\MpesaStkRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An M-Pesa Express prompt and how it ended (SPEC §13). `status` is pending until Safaricom answers; the app polls
 * GET payments/{id} until then. `for` says what it pays: a contribution (its schedule), a fine or a loan; `schedule`
 * is kept for contributions and is null otherwise.
 *
 * @mixin MpesaStkRequest
 */
final class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'method' => 'mpesa_stk',
            'status' => $this->status->value,
            'amount' => $this->amount_minor,
            'paid_amount' => $this->paid_amount_minor,
            'for' => ['type' => $this->purpose(), 'id' => $this->schedule_id ?? $this->fine_id ?? $this->loan_id, 'name' => $this->purposeName()],
            'schedule' => $this->schedule_id === null ? null : ['id' => $this->schedule_id, 'name' => $this->schedule?->name],
            'member' => ['id' => $this->member_id, 'member_no' => $this->member->member_no, 'name' => $this->member->user->name],
            'phone' => $this->phone_masked,
            'account_reference' => $this->account_reference,
            'mpesa_receipt' => $this->mpesa_receipt,
            'result' => $this->result_code === null && $this->result_desc === null
                ? null
                : ['code' => $this->result_code, 'description' => $this->result_desc],
            'contribution_id' => $this->contribution_id,
            'requested_at' => $this->created_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'settled_at' => $this->settled_at?->toIso8601String(),
        ];
    }
}
