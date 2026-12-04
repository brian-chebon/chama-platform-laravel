<?php

declare(strict_types=1);

namespace App\Domain\Approvals\Models;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One official asks, another decides (SPEC §1, §3, ADR 0009). The subject is what is being decided, such as a fine to
 * waive; the action says what approving it does.
 *
 * @property string $id
 * @property string $group_id
 * @property ApprovalAction $action
 * @property string $subject_type
 * @property string $subject_id
 * @property string $maker_id
 * @property string $reason
 * @property array<string, string>|null $details
 * @property ApprovalStatus $status
 * @property string|null $checker_id
 * @property string|null $decision_note
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model $subject
 * @property-read Membership $maker
 * @property-read Membership|null $checker
 */
#[Fillable(['group_id', 'action', 'subject_type', 'subject_id', 'maker_id', 'reason', 'details', 'status', 'checker_id', 'decision_note', 'decided_at'])]
class Approval extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ApprovalAction::class,
            'details' => 'array',
            'status' => ApprovalStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'maker_id');
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'checker_id');
    }

    public function isPending(): bool
    {
        return $this->status === ApprovalStatus::Pending;
    }
}
