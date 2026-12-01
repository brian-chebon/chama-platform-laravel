<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Contributions\Models\ContributionSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A contribution schedule, as the app keeps it offline to record cash against (SPEC §6, §14).
 *
 * @mixin ContributionSchedule
 */
final class ContributionScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'amount' => $this->amount_minor,
            'frequency' => $this->frequency->value,
            'due_day' => $this->due_day,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'active' => $this->active,
        ];
    }
}
