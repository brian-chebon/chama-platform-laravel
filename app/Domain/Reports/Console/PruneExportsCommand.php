<?php

declare(strict_types=1);

namespace App\Domain\Reports\Console;

use App\Domain\Reports\Models\ReportExport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes exports older than a week, files first (SPEC §19): a statement left on the server is one more copy of the
 * group's books to protect.
 */
#[Description('Delete exported statements older than a week, with their files (SPEC §19)')]
#[Signature('reports:prune-exports')]
final class PruneExportsCommand extends Command
{
    public function handle(): int
    {
        $disk = Storage::disk(config()->string('documents.disk'));
        $deleted = 0;

        ReportExport::query()
            ->withoutGlobalScopes()
            ->where('created_at', '<', Date::now()->subDays(ReportExport::KEEP_DAYS))
            ->chunkById(200, function ($exports) use ($disk, &$deleted): void {
                foreach ($exports as $export) {
                    if ($export->path !== null) {
                        $disk->delete($export->path);
                    }

                    $export->delete();
                    $deleted++;
                }
            });

        $this->info("Deleted {$deleted} export(s).");

        return self::SUCCESS;
    }
}
