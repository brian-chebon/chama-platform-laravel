<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Reports\Models\ReportExport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A statement exported in the background (SPEC §19). `filename` and `size_bytes` once it is `ready`; download it with
 * `GET reports/exports/{id}/download` within a week.
 *
 * @mixin ReportExport
 */
final class ReportExportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'report' => $this->report->value,
            'format' => $this->format->value,
            'as_of' => $this->as_of?->toDateString(),
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
            'status' => $this->status->value,
            'filename' => $this->filename,
            'size_bytes' => $this->size_bytes,
            // Written in English; read in the reader's language.
            'problem' => $this->problem === null ? null : __($this->problem),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
