<?php

declare(strict_types=1);

namespace App\Domain\Groups\Tenancy;

use App\Domain\Groups\Exceptions\CrossTenantWrite;
use App\Domain\Groups\Exceptions\MissingCurrentGroup;
use App\Domain\Groups\Models\Group;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Makes a model tenant-owned (CLAUDE.md rule 1).
 *
 * - Every query is limited to the current group by GroupScope.
 * - On create, group_id is filled from the current group. Saving a row for another group while one is current throws.
 *
 * The documented bypasses of withoutGlobalScope(GroupScope::class) are the super-admin back office,
 * User::memberships() listing a person's groups, StkRequestLocator reading which group an M-Pesa callback is for, and
 * C2bGroupLocator reading which group owns the paybill or till a C2B payment went to.
 * An arch test checks every tenant model uses this trait.
 *
 * @mixin Model
 */
trait BelongsToGroup
{
    public static function bootBelongsToGroup(): void
    {
        static::addGlobalScope(new GroupScope);

        static::creating(function (Model $model): void {
            $current = resolve(CurrentGroup::class)->id();
            $groupId = $model->getAttribute('group_id');

            if ($groupId === null) {
                $model->setAttribute('group_id', $current ?? throw MissingCurrentGroup::forModel($model::class));

                return;
            }

            if ($current !== null && $groupId !== $current) {
                throw CrossTenantWrite::forModel($model::class, (string) $groupId, $current);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('group_id')) {
                throw CrossTenantWrite::forModel($model::class, (string) $model->getAttribute('group_id'), (string) $model->getOriginal('group_id'));
            }
        });
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
