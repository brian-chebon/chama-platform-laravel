<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Documents\Enums\TextStatus;
use App\Domain\Documents\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A group document version (SPEC §9). The text itself is not sent: it is for the AI, and the file is the record.
 *
 * @mixin Document
 */
final class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'title' => $this->title,
            'version' => $this->version,
            'filename' => $this->filename,
            'size_bytes' => $this->size_bytes,
            // Whether the AI can read it: false for a scanned PDF, which holds pictures of the pages.
            'readable' => $this->text_status === TextStatus::Ready,
            'text_status' => $this->text_status->value,
            'uploaded_by' => $this->whenLoaded('uploader', fn (): ?string => $this->uploader?->user?->name),
            'uploaded_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
