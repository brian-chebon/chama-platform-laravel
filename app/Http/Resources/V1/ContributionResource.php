<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Contributions\Models\Contribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Contribution
 */
final class ContributionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'schedule' => ['id' => $this->schedule_id, 'name' => $this->schedule->name],
            'member' => ['id' => $this->member_id, 'member_no' => $this->member->member_no, 'name' => $this->member->user->name],
            'amount' => $this->amount_minor,
            'method' => $this->method->value,
            'received_on' => $this->received_on->toDateString(),
            'voided' => $this->isVoided(),
            'void_reason' => $this->void_reason,
            'recorded_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
