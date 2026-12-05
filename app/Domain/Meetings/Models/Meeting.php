<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Models;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Sync\Syncs;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A group meeting (SPEC §9): when and where, the agenda, who came, and the minutes. Synced to the app, so the
 * treasurer and secretary can mark attendance offline (SPEC §14).
 *
 * @property string $id
 * @property string $group_id
 * @property string $title
 * @property Carbon $scheduled_at
 * @property string|null $location
 * @property string|null $agenda
 * @property MeetingStatus $status
 * @property string|null $created_by
 * @property Carbon|null $closed_at
 * @property string|null $closed_by
 * @property string|null $cancel_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, MeetingAttendance> $attendance
 * @property-read MeetingMinutes|null $minutes
 * @property-read Membership|null $creator
 */
#[Fillable(['title', 'scheduled_at', 'location', 'agenda', 'status', 'created_by', 'closed_at', 'closed_by', 'cancel_reason'])]
class Meeting extends Model
{
    use BelongsToGroup, HasUlids, Syncs;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'closed_at' => 'datetime',
            'status' => MeetingStatus::class,
        ];
    }

    /**
     * @return HasMany<MeetingAttendance, $this>
     */
    public function attendance(): HasMany
    {
        return $this->hasMany(MeetingAttendance::class);
    }

    /**
     * @return HasOne<MeetingMinutes, $this>
     */
    public function minutes(): HasOne
    {
        return $this->hasOne(MeetingMinutes::class);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'created_by');
    }

    public function isScheduled(): bool
    {
        return $this->status === MeetingStatus::Scheduled;
    }
}
