<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Groups\Models\Membership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the signed-in person's memberships, with its group: what the app's group switcher lists.
 *
 * @mixin Membership
 */
final class MyMembershipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'member_no' => $this->member_no,
            'role' => $this->role->value,
            'status' => $this->status->value,
            'joined_at' => $this->joined_at?->toDateString(),
            'abilities' => $this->role->abilities(),
            'group' => new GroupResource($this->whenLoaded('group')),
        ];
    }
}
