<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One entry in a group's change log (SPEC §14): a synced model was created, updated or (when `deleted`) deleted.
 *
 * @property int $id
 * @property string $group_id
 * @property int $seq
 * @property string $model
 * @property string $model_id
 * @property bool $deleted
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['group_id', 'seq', 'model', 'model_id', 'deleted'])]
class SyncChange extends Model
{
    use BelongsToGroup;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'deleted' => 'boolean',
        ];
    }
}
