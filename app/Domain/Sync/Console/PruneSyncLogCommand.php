<?php

declare(strict_types=1);

namespace App\Domain\Sync\Console;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Sync\Models\SyncChange;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Keeps the change log small (SPEC §14):
 *
 * - Compaction: an entry for an object that has a later entry is deleted. Every cursor before the later entry still
 *   reaches it, so no app misses anything.
 * - Tombstones older than 90 days are deleted, and groups.sync_floor rises to the highest pruned number. An app whose
 *   cursor is below the floor gets 410 `sync_reset_required` and pulls again from the start.
 */
#[Description('Compact the sync change log and prune tombstones older than 90 days')]
#[Signature('sync:prune {--days=90 : Keep tombstones this many days}')]
final class PruneSyncLogCommand extends Command
{
    public function handle(CurrentGroup $currentGroup): int
    {
        $cutoff = now()->subDays((int) $this->option('days'));
        $compacted = 0;
        $pruned = 0;

        foreach (Group::query()->oldest()->get() as $group) {
            [$c, $p] = $currentGroup->run($group, fn (): array => [$this->compact(), $this->pruneTombstones($group, $cutoff)]);
            $compacted += $c;
            $pruned += $p;
        }

        $this->info("Compacted {$compacted} superseded entries and pruned {$pruned} old tombstones.");

        return self::SUCCESS;
    }

    private function compact(): int
    {
        $deleted = 0;

        $superseded = SyncChange::query()
            ->selectRaw('model, model_id, MAX(seq) AS latest')
            ->groupBy('model', 'model_id')
            ->havingRaw('COUNT(*) > 1')
            ->toBase()
            ->get();

        foreach ($superseded as $row) {
            $deleted += SyncChange::query()
                ->where('model', $row->model)
                ->where('model_id', $row->model_id)
                ->where('seq', '<', $row->latest)
                ->delete();
        }

        return $deleted;
    }

    private function pruneTombstones(Group $group, \DateTimeInterface $cutoff): int
    {
        $old = SyncChange::query()->where('deleted', true)->where('created_at', '<', $cutoff);
        $floor = (int) (clone $old)->max('seq');

        if ($floor === 0) {
            return 0;
        }

        $deleted = $old->delete();

        if ($floor > $group->sync_floor) {
            $group->forceFill(['sync_floor' => $floor])->save();
        }

        return $deleted;
    }
}
