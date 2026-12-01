<?php

declare(strict_types=1);

namespace App\Domain\Groups\Models;

use App\Domain\Sync\Syncs;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Models\User;
use Database\Factories\Domain\MembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person's place in one group: their member number, role and status. Ledger sub-ledger lines point at a membership,
 * not at the user, so a person's money in one group never mixes with another.
 *
 * @property string $id
 * @property string $group_id
 * @property int $user_id
 * @property string $member_no
 * @property MembershipRole $role
 * @property MembershipStatus $status
 * @property Carbon|null $joined_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Group $group
 * @property-read User $user
 */
#[Fillable(['group_id', 'user_id', 'member_no', 'role', 'status', 'joined_at'])]
#[UseFactory(MembershipFactory::class)]
class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use BelongsToGroup, HasFactory, HasUlids, Syncs;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MembershipRole::class,
            'status' => MembershipStatus::class,
            'joined_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    public function isOfficial(): bool
    {
        return $this->role->isOfficial();
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', MembershipStatus::Active);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function officials(Builder $query): void
    {
        $query->whereIn('role', [MembershipRole::Treasurer, MembershipRole::Secretary, MembershipRole::Chairperson]);
    }
}
