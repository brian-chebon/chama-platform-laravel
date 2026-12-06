<?php

declare(strict_types=1);

namespace App\Domain\Ai\Models;

use App\Domain\Ai\Data\MinutesSummaryContent;
use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Meetings\Models\Meeting;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An AI summary of a meeting's notes (SPEC §20b), for the officials only. It never becomes the minutes by itself: an
 * official copies it into them, and the secretary reviews them before publishing.
 *
 * @property string $id
 * @property string $group_id
 * @property string $meeting_id
 * @property string|null $requested_by
 * @property SummaryStatus $status
 * @property string $source_hash
 * @property int|null $prompt_version
 * @property string|null $model
 * @property array<mixed>|null $content
 * @property string|null $problem
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Meeting $meeting
 * @property-read Membership|null $requester
 */
#[Fillable(['meeting_id', 'requested_by', 'status', 'source_hash', 'prompt_version', 'model', 'content', 'problem'])]
#[Table(name: 'minutes_summaries')]
class MinutesSummary extends Model
{
    use BelongsToGroup, HasUlids;

    public static function hashOf(string $notes): string
    {
        return hash('sha256', trim($notes));
    }

    public function contentData(): ?MinutesSummaryContent
    {
        return $this->status === SummaryStatus::Ready && $this->content !== null
            ? MinutesSummaryContent::fromArray($this->content)
            : null;
    }

    /** Made from notes that have changed since. */
    public function isStaleFor(?string $notes): bool
    {
        return $notes !== null && $this->source_hash !== self::hashOf($notes);
    }

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requested_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SummaryStatus::class,
            'content' => 'array',
            'prompt_version' => 'integer',
        ];
    }
}
