<?php

declare(strict_types=1);

namespace App\Domain\Payments\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Payments\Enums\ReconciliationIssueStatus;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Something about the group's money that officials have to look at (SPEC §10, ADR 0011): a payment waiting in 2900,
 * a prompt nobody could settle, a receipt or amount that doesn't add up. One per kind and subject, so raising it again
 * is harmless; once resolved it stays resolved.
 *
 * @property string $id
 * @property string $group_id
 * @property ReconciliationIssueType $type
 * @property string $subject_type
 * @property string $subject_id
 * @property ReconciliationIssueStatus $status
 * @property string|null $resolution
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model $subject
 */
#[Fillable(['type', 'subject_type', 'subject_id', 'status', 'resolution', 'resolved_at'])]
class ReconciliationIssue extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * Opens the issue for $subject, or returns the one already there.
     */
    public static function raise(ReconciliationIssueType $type, Model $subject): self
    {
        return self::query()->firstOrCreate(
            ['type' => $type, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey()],
            ['status' => ReconciliationIssueStatus::Open],
        );
    }

    /**
     * Closes the open issue of this kind for $subject, if there is one. Returns how many were closed (0 or 1).
     */
    public static function resolve(ReconciliationIssueType $type, Model $subject, string $resolution): int
    {
        return self::query()
            ->where('type', $type)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('status', ReconciliationIssueStatus::Open)
            ->update(['status' => ReconciliationIssueStatus::Resolved, 'resolution' => $resolution, 'resolved_at' => now()]);
    }

    public function isOpen(): bool
    {
        return $this->status === ReconciliationIssueStatus::Open;
    }

    public function close(string $resolution): void
    {
        $this->forceFill(['status' => ReconciliationIssueStatus::Resolved, 'resolution' => $resolution, 'resolved_at' => now()])->save();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ReconciliationIssueType::class,
            'status' => ReconciliationIssueStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
