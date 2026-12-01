<?php

declare(strict_types=1);

namespace App\Domain\Groups\Models;

use App\Domain\Groups\Enums\GroupType;
use App\Domain\Ledger\Models\Account;
use Database\Factories\Domain\GroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A chama, welfare group or SACCO: the tenant. Groups are not tenant-scoped themselves; access to one is checked by
 * membership (ResolveCurrentGroup).
 *
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property GroupType $type
 * @property string $locale
 * @property string $timezone
 * @property array<string, mixed>|null $settings
 * @property int $sync_seq
 * @property int $sync_floor
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'slug', 'type', 'locale', 'timezone', 'settings'])]
#[UseFactory(GroupFactory::class)]
class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => GroupType::class,
            'settings' => 'array',
            'sync_seq' => 'integer',
            'sync_floor' => 'integer',
        ];
    }

    /**
     * Queries memberships of this group without needing it to be the current group.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class)->withoutGlobalScopes();
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class)->withoutGlobalScopes();
    }
}
