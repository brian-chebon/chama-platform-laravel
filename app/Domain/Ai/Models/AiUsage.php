<?php

declare(strict_types=1);

namespace App\Domain\Ai\Models;

use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One Claude request's tokens (SPEC §20): the log the monthly cap is checked against.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $membership_id
 * @property AiFeature $feature
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cache_write_tokens
 * @property int $cache_read_tokens
 * @property string|null $stop_reason
 * @property string|null $request_id
 * @property Carbon $created_at
 */
#[Fillable(['membership_id', 'feature', 'model', 'input_tokens', 'output_tokens', 'cache_write_tokens', 'cache_read_tokens', 'stop_reason', 'request_id'])]
#[Table(name: 'ai_usage')]
class AiUsage extends Model
{
    use BelongsToGroup, HasUlids;

    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'feature' => AiFeature::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cache_write_tokens' => 'integer',
            'cache_read_tokens' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
