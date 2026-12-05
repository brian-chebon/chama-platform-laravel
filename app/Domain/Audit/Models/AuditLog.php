<?php

declare(strict_types=1);

namespace App\Domain\Audit\Models;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing an official did in the group (SPEC §24), written by RecordOfficialActions.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $membership_id
 * @property int|null $user_id
 * @property string $action The route name without its prefix, e.g. `fines.waiver.update`.
 * @property string $channel `web` or `api`.
 * @property array<string, string>|null $subject The ids in the route, e.g. `{"fine": "01J…"}`.
 * @property string $outcome `done`, `refused` (validation, a rule or a permission said no) or `failed` (a server error).
 * @property int $status
 * @property string|null $ip
 * @property string|null $user_agent
 * @property CarbonImmutable $created_at
 * @property-read Membership|null $membership
 * @property-read User|null $user
 */
#[Unguarded]
final class AuditLog extends Model
{
    use BelongsToGroup, HasUlids;

    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'subject' => 'array',
            'status' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
