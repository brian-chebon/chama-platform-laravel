<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\PersonalAccessToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * One signed-in device: a Sanctum token and its device row. The FCM token itself is never sent back.
 *
 * @mixin PersonalAccessToken
 */
final class DeviceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $current = $request->user()?->currentAccessToken();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'platform' => $this->device?->platform,
            'push_enabled' => $this->device?->fcm_token !== null,
            'current' => $current instanceof SanctumToken && $current->getKey() === $this->id,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
