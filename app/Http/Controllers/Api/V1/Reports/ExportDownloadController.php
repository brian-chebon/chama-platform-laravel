<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Reports\Enums\ExportStatus;
use App\Domain\Reports\Models\ReportExport;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads one of the official's own ready exports (SPEC §19); anyone else's, or one not ready, is a 404. The web app
 * uses this controller too.
 */
#[Group('Reports')]
final class ExportDownloadController extends Controller
{
    #[Endpoint('Download an export', 'Officials only, and only your own ready exports: the file itself.')]
    #[Response(status: 404, description: 'Not one of your ready exports')]
    public function __invoke(string $export, CurrentGroup $currentGroup): StreamedResponse
    {
        Gate::authorize('view-reports');

        $file = ReportExport::query()
            ->where('membership_id', $currentGroup->membership()->getKey())
            ->where('status', ExportStatus::Ready)
            ->whereKey($export)
            ->firstOrFail();

        $disk = Storage::disk(config()->string('documents.disk'));
        abort_unless($file->path !== null && $disk->exists($file->path), 404);

        return $disk->download($file->path, (string) $file->filename, ['Content-Type' => $file->format->mimeType()]);
    }
}
