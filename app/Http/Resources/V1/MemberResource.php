<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Groups\Models\Membership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member as other members of the group see them. The phone number is shown only to officials and to the member
 * themselves (CLAUDE.md rule 6).
 *
 * @mixin Membership
 */
final class MemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'member_no' => $this->member_no,
            'name' => $this->user->name,
            'role' => $this->role->value,
            'status' => $this->status->value,
            'joined_at' => $this->joined_at?->toDateString(),
            'phone' => $this->when(
                $request->user()?->can('viewContactDetails', $this->resource) ?? false,
                fn () => $this->user->phone,
            ),
        ];
    }
}
