<?php

declare(strict_types=1);

namespace App\Domain\Meetings\Models;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Meetings\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One member's attendance at one meeting. Marking again replaces it: the last writer wins (SPEC §14).
 *
 * @property string $id
 * @property string $group_id
 * @property string $meeting_id
 * @property string $member_id
 * @property AttendanceStatus $status
 * @property Carbon|null $arrived_at
 * @property string|null $note
 * @property string|null $marked_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Meeting $meeting
 * @property-read Membership $member
 */
#[Fillable(['meeting_id', 'member_id', 'status', 'arrived_at', 'note', 'marked_by'])]
#[Table(name: 'meeting_attendance')]
class MeetingAttendance extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => AttendanceStatus::class, 'arrived_at' => 'datetime'];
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
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }
}
