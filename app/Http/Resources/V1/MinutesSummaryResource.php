<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Ai\Models\MinutesSummary;
use App\Domain\Meetings\Models\MeetingMinutes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An AI summary of a meeting's notes (SPEC §20b), for officials. `stale` says the notes changed after it was made;
 * `as_minutes` is the summary written as minutes and resolutions, ready to copy into the editor.
 *
 * @mixin MinutesSummary
 */
final class MinutesSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $notes = MeetingMinutes::query()->where('meeting_id', $this->meeting_id)->value('body');
        $content = $this->contentData();

        return [
            'id' => $this->id,
            'meeting_id' => $this->meeting_id,
            'status' => $this->status->value,
            'stale' => $this->isStaleFor(is_string($notes) ? $notes : null),
            'summary' => $content?->toArray(),
            'as_minutes' => $content?->asMinutes(),
            // Written by the job in English; read in the reader's language.
            'problem' => $this->problem === null ? null : __($this->problem),
            'model' => $this->model,
            'prompt_version' => $this->prompt_version,
            'requested_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
