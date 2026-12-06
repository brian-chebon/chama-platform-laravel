<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Messages;

use App\Domain\Notifications\NotificationType;
use App\Domain\Reports\Enums\ReportKind;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Shared\QueueName;
use Illuminate\Queue\Attributes\Queue;

/**
 * A statement the official asked to export is ready to download (SPEC §19).
 */
#[Queue(QueueName::Notifications)]
final class ExportReady extends GroupMessage
{
    public function __construct(string $groupId, string $groupName, public readonly string $report, public readonly string $format)
    {
        parent::__construct($groupId, $groupName);
    }

    public function type(): NotificationType
    {
        return NotificationType::ExportReady;
    }

    public function title(): string
    {
        return __(':report is ready to download', ['report' => ReportKind::from($this->report)->label()]);
    }

    public function body(): string
    {
        return __('Download it from Reports within :days days.', ['days' => ReportExport::KEEP_DAYS]);
    }

    /** The reports page: on the web, where the file is downloaded, and the app's summary of the books. */
    public function path(): string
    {
        return '/reports';
    }
}
