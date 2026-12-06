<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Enums\BatchStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One Message Batch sent to the AI provider (ADR 0016). It belongs to no group: one batch carries the month's notes
 * of every group, and each note says which group it is for.
 *
 * @property string $id
 * @property AiFeature $feature
 * @property string $provider_id
 * @property BatchStatus $status
 * @property int $requests
 * @property Carbon|null $ended_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['feature', 'provider_id', 'status', 'requests', 'ended_at'])]
#[Table(name: 'ai_batches')]
class AiBatch extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'feature' => AiFeature::class,
            'status' => BatchStatus::class,
            'requests' => 'integer',
            'ended_at' => 'datetime',
        ];
    }
}
