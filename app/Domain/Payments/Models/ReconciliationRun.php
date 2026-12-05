<?php

declare(strict_types=1);

namespace App\Domain\Payments\Models;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Payments\Enums\ReconciliationTrigger;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One reconciliation of a group's M-Pesa payments against its books (SPEC §10, ADR 0011).
 *
 * @property string $id
 * @property string $group_id
 * @property ReconciliationTrigger $trigger
 * @property string|null $requested_by
 * @property int $requeried
 * @property int $settled
 * @property int $unreachable
 * @property int $issues_opened
 * @property int $issues_closed
 * @property Money $suspense_ledger_minor
 * @property Money $suspense_records_minor
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Membership|null $requester
 */
#[Fillable([
    'trigger', 'requested_by', 'requeried', 'settled', 'unreachable', 'issues_opened', 'issues_closed',
    'suspense_ledger_minor', 'suspense_records_minor', 'started_at', 'finished_at',
])]
class ReconciliationRun extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger' => ReconciliationTrigger::class,
            'requeried' => 'integer',
            'settled' => 'integer',
            'unreachable' => 'integer',
            'issues_opened' => 'integer',
            'issues_closed' => 'integer',
            'suspense_ledger_minor' => MoneyCast::class,
            'suspense_records_minor' => MoneyCast::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requested_by');
    }

    public function suspenseDifference(): Money
    {
        return $this->suspense_ledger_minor->minus($this->suspense_records_minor);
    }
}
