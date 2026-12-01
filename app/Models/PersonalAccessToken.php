<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Sanctum's token, plus the device it was issued to. Registered with Sanctum::usePersonalAccessTokenModel().
 *
 * @property-read Device|null $device
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    /**
     * @return HasOne<Device, $this>
     */
    public function device(): HasOne
    {
        return $this->hasOne(Device::class);
    }
}
