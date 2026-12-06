<?php

declare(strict_types=1);

namespace App\Domain\Reports\Jobs;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Notifications\Messages\ExportReady;
use App\Domain\Notifications\Notifier;
use App\Domain\Reports\Enums\ExportFormat;
use App\Domain\Reports\Enums\ExportStatus;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Reports\ReportRows;
use App\Domain\Shared\QueueName;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Localizable;
use OpenSpout\Common\Entity\Style\Style;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Throwable;

/**
 * Makes one export's file (SPEC §19): the statement's rows in the requester's language, as an Excel workbook (amounts
 * as numbers, so the spreadsheet can add them up) or a PDF, saved on the private disk; then the requester is told.
 */
#[Queue(QueueName::Default)]
#[Tries(3)]
#[Backoff([10, 60])]
final class BuildExport implements ShouldQueue
{
    use Localizable;
    use Queueable;

    public function __construct(public readonly string $exportId, public readonly string $groupId) {}

    public function handle(CurrentGroup $current, ReportRows $reportRows, Notifier $notifier): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group instanceof Group) {
            return;
        }

        $current->run($group, function () use ($group, $reportRows, $notifier): void {
            $export = ReportExport::query()->with('requester.user')->find($this->exportId);

            if (! $export instanceof ReportExport || $export->status !== ExportStatus::Queued) {
                return;
            }

            $locale = $export->requester?->user->preferredLocale() ?? 'en';

            $this->withLocale($locale, function () use ($export, $group, $reportRows, $locale): void {
                // Dates are stored as days; read them back as days in the group's timezone.
                $day = fn (?CarbonInterface $date): CarbonImmutable => CarbonImmutable::parse($date?->toDateString() ?? 'today', $group->timezone);
                [$asOf, $from, $to] = [$day($export->as_of), $day($export->from), $day($export->to)];
                $rows = $reportRows->for($export->report, $asOf, $from, $to);
                $on = $export->report->isPeriod() ? "{$from->toDateString()}_{$to->toDateString()}" : $asOf->toDateString();

                $contents = match ($export->format) {
                    ExportFormat::Xlsx => $this->xlsx($rows),
                    ExportFormat::Pdf => $this->pdf($export, $group, $rows, $locale, $from, $to, $asOf),
                };

                $path = "groups/{$group->id}/exports/{$export->id}.{$export->format->value}";
                Storage::disk(config()->string('documents.disk'))->put($path, $contents);

                $export->fill([
                    'status' => ExportStatus::Ready,
                    'path' => $path,
                    'filename' => Str::slug($group->name)."-{$export->report->value}-{$on}.{$export->format->value}",
                    'size_bytes' => strlen($contents),
                ])->save();
            });

            if ($export->status === ExportStatus::Ready && $export->requester !== null) {
                $notifier->send($export->requester->user, new ExportReady($group->id, $group->name, $export->report->value, $export->format->value));
            }
        });
    }

    /**
     * Retries are used up: the export is marked failed, so the page stops waiting and offers to try again.
     */
    public function failed(?Throwable $e): void
    {
        $group = Group::query()->find($this->groupId);

        if ($group instanceof Group) {
            resolve(CurrentGroup::class)->run($group, fn () => ReportExport::query()
                ->whereKey($this->exportId)
                ->where('status', ExportStatus::Queued)
                ->update(['status' => ExportStatus::Failed, 'problem' => 'The file could not be made. Try again.']));
        }
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function xlsx(array $rows): string
    {
        $file = sys_get_temp_dir().'/export-'.Str::ulid().'.xlsx';

        try {
            $writer = SimpleExcelWriter::create($file)->noHeaderRow();
            $bold = new Style()->withFontBold(true);

            foreach ($rows as $i => $row) {
                // Amounts as numbers; the header and the totals (no account code) in bold.
                $cells = [];

                foreach ($row as $column => $cell) {
                    $cells[] = $i > 0 && $column >= 2 && is_numeric($cell) ? (float) $cell : $cell;
                }

                $writer->addRow($cells, $i === 0 || $row[0] === '' ? $bold : null);
            }

            $writer->close();

            return (string) file_get_contents($file);
        } finally {
            File::delete($file);
        }
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function pdf(ReportExport $export, Group $group, array $rows, string $locale, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf): string
    {
        $date = fn (CarbonImmutable $day): string => $this->format($day, $locale, 'D MMM YYYY');

        return Pdf::loadView('reports.export', [
            'group' => $group,
            'title' => $export->report->label(),
            'period' => $export->report->isPeriod()
                ? __(':from to :to', ['from' => $date($from), 'to' => $date($to)])
                : __('On :date', ['date' => $date($asOf)]),
            'rows' => $rows,
            'locale' => $locale,
            'generatedAt' => $this->format(CarbonImmutable::now($group->timezone), $locale, 'D MMM YYYY, HH:mm'),
        ])
            ->setPaper('a4')
            ->setOption('enable_javascript', false)
            ->output();
    }

    private function format(CarbonImmutable $day, string $locale, string $format): string
    {
        $localised = $day->locale($locale);

        return ($localised instanceof CarbonInterface ? $localised : $day)->isoFormat($format);
    }
}
