<?php

declare(strict_types=1);

namespace App\Domain\Reports\Actions;

use App\Domain\Groups\Models\Membership;
use App\Domain\Reports\Enums\ExportFormat;
use App\Domain\Reports\Enums\ExportStatus;
use App\Domain\Reports\Enums\ReportKind;
use App\Domain\Reports\Jobs\BuildExport;
use App\Domain\Reports\Models\ReportExport;
use Carbon\CarbonImmutable;

/**
 * Queues a statement to be made into a file (SPEC §19). The period is fixed now, so the file shows what the official
 * asked for even if it is made a minute later; the official is told when it is ready.
 */
final readonly class RequestExport
{
    public function handle(Membership $by, ReportKind $report, ExportFormat $format, CarbonImmutable $asOf, CarbonImmutable $from, CarbonImmutable $to): ReportExport
    {
        $export = ReportExport::query()->create([
            'membership_id' => $by->getKey(),
            'report' => $report,
            'format' => $format,
            'as_of' => $report->isPeriod() ? null : $asOf->toDateString(),
            'from' => $report->isPeriod() ? $from->toDateString() : null,
            'to' => $report->isPeriod() ? $to->toDateString() : null,
            'status' => ExportStatus::Queued,
        ]);

        dispatch(new BuildExport($export->id, $export->group_id))->afterCommit();

        return $export;
    }
}
