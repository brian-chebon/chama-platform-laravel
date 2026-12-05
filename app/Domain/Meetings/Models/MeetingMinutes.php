<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Models;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Meetings\Enums\MinutesStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A meeting's minutes and resolutions (SPEC §9): typed now; voice notes and AI summaries come with Phase 4.
 *
 * @property string $id
 * @property string $group_id
 * @property string $meeting_id
 * @property string $body
 * @property list<string>|null $resolutions
 * @property MinutesStatus $status
 * @property string|null $drafted_by
 * @property string|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $published_by
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Meeting $meeting
 * @property-read Membership|null $drafter
 */
#[Fillable(['meeting_id', 'body', 'resolutions', 'status', 'drafted_by', 'reviewed_by', 'reviewed_at', 'published_by', 'published_at'])]
#[Table(name: 'meeting_minutes')]
class MeetingMinutes extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolutions' => 'array',
            'status' => MinutesStatus::class,
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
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
    public function drafter(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'drafted_by');
    }

    public function isPublished(): bool
    {
        return $this->status === MinutesStatus::Published;
    }
}
