<?php

declare(strict_types=1);

namespace App\Domain\Reports\Models;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Reports\Enums\ExportFormat;
use App\Domain\Reports\Enums\ExportStatus;
use App\Domain\Reports\Enums\ReportKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A statement exported as Excel or PDF in the background (SPEC §19), for the official who asked. Kept for a week
 * (KEEP_DAYS), then pruned with its file.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $membership_id
 * @property ReportKind $report
 * @property ExportFormat $format
 * @property CarbonImmutable|null $as_of
 * @property CarbonImmutable|null $from
 * @property CarbonImmutable|null $to
 * @property ExportStatus $status
 * @property string|null $path
 * @property string|null $filename
 * @property int|null $size_bytes
 * @property string|null $problem
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Membership|null $requester
 */
#[Fillable(['membership_id', 'report', 'format', 'as_of', 'from', 'to', 'status', 'path', 'filename', 'size_bytes', 'problem'])]
#[Hidden(['path'])]
#[Table(name: 'report_exports')]
class ReportExport extends Model
{
    use BelongsToGroup;
    use HasUlids;

    public const int KEEP_DAYS = 7;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'report' => ReportKind::class,
            'format' => ExportFormat::class,
            'as_of' => 'date',
            'from' => 'date',
            'to' => 'date',
            'status' => ExportStatus::class,
            'size_bytes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }
}
