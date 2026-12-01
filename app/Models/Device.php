<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Identity\Enums\DevicePlatform;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One app sign-in: a Sanctum token plus what the phone told us about itself (SPEC §12).
 *
 * Deleting the token deletes the device (foreign key cascade), so revoking a device also stops its push messages.
 *
 * @property int $id
 * @property int $user_id
 * @property int $personal_access_token_id
 * @property DevicePlatform|null $platform
 * @property string|null $fcm_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read PersonalAccessToken $token
 */
#[Fillable(['user_id', 'personal_access_token_id', 'platform', 'fcm_token'])]
#[Hidden(['fcm_token'])]
class Device extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<PersonalAccessToken, $this>
     */
    public function token(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class, 'personal_access_token_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
        ];
    }
}
