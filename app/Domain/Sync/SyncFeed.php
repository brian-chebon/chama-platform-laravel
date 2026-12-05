<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Sync\Exceptions\SyncCursorExpired;
use App\Domain\Sync\Models\SyncChange;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads the current group's change log after a cursor (SPEC §14).
 *
 * A page lists each changed object once, with its current state (or as a tombstone if it is gone), so replaying the log
 * from the start gives a full copy. The cursor is the last sequence number read.
 */
final readonly class SyncFeed
{
    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * @return array{entries: list<array{model: string, id: string, object: Model|null, deleted_at: string|null}>, next_cursor: int, has_more: bool}
     *
     * @throws SyncCursorExpired
     */
    public function page(?int $cursor, int $limit): array
    {
        // A first pull (no cursor) has nothing to be stale about; a cursor below the pruned floor may have missed a
        // deletion.
        if ($cursor !== null && $cursor < $this->currentGroup->get()->sync_floor) {
            throw new SyncCursorExpired;
        }

        $cursor ??= 0;

        $rows = SyncChange::query()->where('seq', '>', $cursor)->orderBy('seq')->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);

        // The newest entry per object wins: only its current state matters.
        $latest = [];

        foreach ($rows as $row) {
            unset($latest[$row->model.':'.$row->model_id]);
            $latest[$row->model.':'.$row->model_id] = $row;
        }

        $objects = $this->load(array_values($latest));
        $entries = [];

        foreach ($latest as $key => $row) {
            $object = $row->deleted ? null : ($objects[$key] ?? null);

            $entries[] = [
                'model' => $row->model,
                'id' => $row->model_id,
                'object' => $object,
                'deleted_at' => $object === null ? ($row->created_at?->toIso8601String() ?? now()->toIso8601String()) : null,
            ];
        }

        return [
            'entries' => $entries,
            'next_cursor' => $rows->last()->seq ?? $cursor,
            'has_more' => $hasMore,
        ];
    }

    /**
     * What each model's API resource needs loaded.
     *
     * @var array<string, list<string>>
     */
    private const array WITH = [
        'member' => ['user'],
        'contribution' => ['schedule', 'member.user'],
        'meeting' => ['minutes', 'attendance.member.user'],
    ];

    /**
     * @param  list<SyncChange>  $rows
     * @return array<string, Model>
     */
    private function load(array $rows): array
    {
        $ids = [];

        foreach ($rows as $row) {
            if (! $row->deleted && isset(SyncLog::MODELS[$row->model])) {
                $ids[$row->model][] = $row->model_id;
            }
        }

        $objects = [];

        foreach ($ids as $model => $modelIds) {
            foreach (SyncLog::MODELS[$model]::query()->with(self::WITH[$model] ?? [])->whereKey($modelIds)->get() as $object) {
                $objects[$model.':'.$object->getKey()] = $object;
            }
        }

        return $objects;
    }
}
