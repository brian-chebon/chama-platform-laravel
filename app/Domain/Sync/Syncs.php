<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use Illuminate\Database\Eloquent\Model;

/**
 * Logs every create, update and delete of the model for app pulls (SPEC §14). The model must be listed in
 * SyncLog::MODELS.
 *
 * Only Eloquent events are seen, so mass updates through the query builder must log their rows themselves.
 *
 * @mixin Model
 */
trait Syncs
{
    public static function bootSyncs(): void
    {
        static::created(fn (Model $model) => resolve(SyncLog::class)->record($model));
        static::updated(fn (Model $model) => resolve(SyncLog::class)->record($model));
        static::deleted(fn (Model $model) => resolve(SyncLog::class)->record($model, deleted: true));
    }
}
