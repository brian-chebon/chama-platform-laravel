<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Ai\Models\AiQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A question to the group's records and its answer (SPEC §20a). Each citation is a passage quoted from a document or
 * a meeting's minutes, with that record's id and title as they were when the answer was made.
 *
 * @mixin AiQuestion
 */
final class AiQuestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'question' => $this->question,
            'status' => $this->status->value,
            'answer' => $this->answer,
            'citations' => $this->citations ?? [],
            // Written by the job in English; read in the reader's language.
            'problem' => $this->problem === null ? null : __($this->problem),
            'sources' => $this->sources,
            'sources_left_out' => $this->sources_left_out,
            'model' => $this->model,
            'prompt_version' => $this->prompt_version,
            'asked_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
