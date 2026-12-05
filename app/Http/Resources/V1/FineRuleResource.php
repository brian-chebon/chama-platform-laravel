<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Fines\Models\FineRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A fine rule (SPEC §6): every member may read the group's rules.
 *
 * @mixin FineRule
 */
final class FineRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type->value,
            'amount' => $this->amount_minor,
            'rate_bp' => $this->rate_bp,
            'schedule' => $this->schedule === null ? null : ['id' => $this->schedule->id, 'name' => $this->schedule->name],
            'grace_days' => $this->grace_days,
            'starts_on' => $this->starts_on->toDateString(),
            'active' => $this->active,
        ];
    }
}
