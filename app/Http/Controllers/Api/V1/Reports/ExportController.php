<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Reports\Actions\RequestExport;
use App\Domain\Reports\Models\ReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ExportReportRequest;
use App\Http\Resources\V1\ReportExportResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * Statements exported as Excel or PDF in the background (SPEC §19), for officials. Each official sees their own.
 */
#[Group('Reports')]
final class ExportController extends Controller
{
    public const int RECENT = 10;

    public function __construct(private readonly CurrentGroup $currentGroup) {}

    #[Endpoint('My exports', 'Officials only. Your last 10 exports in this group, newest first. Each is kept for 7 days.')]
    #[ResponseFromFile('docs/api/responses/reports.exports.index.json')]
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('view-reports');

        return ReportExportResource::collection($this->mine()->latest()->latest('id')->limit(self::RECENT)->get());
    }

    #[Endpoint('Export a statement', 'Officials only. 202: the file is made in the background and you are notified (`export_ready`) when it can be downloaded.')]
    #[ResponseFromFile('docs/api/responses/reports.exports.store.json', status: 202)]
    public function store(ExportReportRequest $request, RequestExport $export): JsonResponse
    {
        Gate::authorize('view-reports');

        $made = $export->handle($this->currentGroup->membership(), $request->report(), $request->exportFormat(), $request->asOf(), $request->from(), $request->to());

        return new ReportExportResource($made)->response()->setStatusCode(202);
    }

    /**
     * @return Builder<ReportExport>
     */
    private function mine(): Builder
    {
        return ReportExport::query()->where('membership_id', $this->currentGroup->membership()->getKey());
    }
}
