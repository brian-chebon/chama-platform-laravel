<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Sync\MutationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * The idempotency log for pushed mutations (SPEC §14): one row per key per group, holding the first result. A repeat
 * of the key gets that result back instead of being applied again.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $membership_id
 * @property string $mutation_id
 * @property string $idempotency_key
 * @property string $type
 * @property string|null $payload_hash
 * @property MutationStatus $status
 * @property string|null $code
 * @property string|null $message
 * @property CarbonImmutable|null $recorded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['group_id', 'membership_id', 'mutation_id', 'idempotency_key', 'type', 'payload_hash', 'status', 'code', 'message', 'recorded_at'])]
class SyncMutation extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MutationStatus::class,
            'recorded_at' => 'datetime',
        ];
    }
}
