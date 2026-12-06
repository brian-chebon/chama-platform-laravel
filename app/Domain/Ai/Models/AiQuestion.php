<?php

declare(strict_types=1);

namespace App\Domain\Ai\Models;

use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member's question to the group's records and its answer (SPEC §20a). Same lifecycle as a minutes summary: queued,
 * then ready, refused or failed.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $membership_id
 * @property string $question
 * @property SummaryStatus $status
 * @property string|null $answer
 * @property list<array{kind: string, id: string, title: string, cited_text: string}>|null $citations
 * @property int $sources
 * @property int $sources_left_out
 * @property int|null $prompt_version
 * @property string|null $model
 * @property string|null $problem
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Membership|null $asker
 */
#[Fillable(['membership_id', 'question', 'status', 'answer', 'citations', 'sources', 'sources_left_out', 'prompt_version', 'model', 'problem'])]
#[Table(name: 'ai_questions')]
class AiQuestion extends Model
{
    use BelongsToGroup, HasUlids;

    public const int MAX_LENGTH = 500;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SummaryStatus::class,
            'citations' => 'array',
            'sources' => 'integer',
            'sources_left_out' => 'integer',
            'prompt_version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }
}
