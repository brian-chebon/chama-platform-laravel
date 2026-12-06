<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Ai\Models\MemberNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member's note on one month (SPEC §20c): the AI's words in `note`, and the figures from the group's books it was
 * written from in `facts` (English, as sent), so the member can check one against the other.
 *
 * @mixin MemberNote
 */
final class MemberNoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'month' => $this->month,
            'status' => $this->status->value,
            'note' => $this->note,
            'locale' => $this->locale,
            'facts' => $this->facts,
            // Written in English; read in the reader's language.
            'problem' => $this->problem === null ? null : __($this->problem),
            'model' => $this->model,
            'prompt_version' => $this->prompt_version,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
