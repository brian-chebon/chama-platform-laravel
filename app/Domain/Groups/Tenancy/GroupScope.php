<?php

declare(strict_types=1);

namespace App\Domain\Groups\Tenancy;

use App\Domain\Groups\Exceptions\MissingCurrentGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits every query on a tenant model to the current group. With no current group it throws instead of returning
 * everyone's rows.
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
final class GroupScope implements Scope
{
    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $groupId = resolve(CurrentGroup::class)->id() ?? throw MissingCurrentGroup::forModel($model::class);

        $builder->where($model->qualifyColumn('group_id'), $groupId);
    }
}
