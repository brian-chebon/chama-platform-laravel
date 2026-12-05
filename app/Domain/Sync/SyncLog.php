<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Sync\Models\SyncChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Writes the change log that app pulls read (SPEC §14).
 *
 * Each entry takes the group's next sequence number. Incrementing groups.sync_seq locks the group row until the
 * surrounding transaction commits, so within a group, entries become visible in sequence order: a reader that has
 * seen number n has seen everything before it, and a cursor never skips a change.
 */
final class SyncLog
{
    /**
     * The models the app keeps offline, by the name the wire format uses.
     *
     * @var array<string, class-string<Model>>
     */
    public const array MODELS = [
        'member' => Membership::class,
        'contribution_schedule' => ContributionSchedule::class,
        'contribution' => Contribution::class,
        'meeting' => Meeting::class,
    ];

    public function record(Model $model, bool $deleted = false): void
    {
        $name = array_search($model::class, self::MODELS, true);
        $groupId = $model->getAttribute('group_id');

        if ($name === false || ! is_string($groupId)) {
            return;
        }

        DB::transaction(function () use ($model, $name, $groupId, $deleted): void {
            Group::query()->whereKey($groupId)->increment('sync_seq');

            SyncChange::query()->create([
                'group_id' => $groupId,
                'seq' => (int) Group::query()->whereKey($groupId)->value('sync_seq'),
                'model' => $name,
                'model_id' => (string) $model->getKey(),
                'deleted' => $deleted,
            ]);
        });
    }

    public static function nameOf(Model $model): ?string
    {
        $name = array_search($model::class, self::MODELS, true);

        return $name === false ? null : $name;
    }
}
