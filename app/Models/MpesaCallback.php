<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The inbox for what Safaricom sends (SPEC §10): each body is stored before any work is done, so Safaricom gets its
 * answer at once and nothing is lost if a worker is down.
 *
 * It isn't a tenant model on purpose. A callback names a CheckoutRequestID or a shortcode, not a group, so the group
 * is only known once ProcessStkCallback or ProcessC2bConfirmation finds it. The body holds the payer's phone number,
 * so it is encrypted, and processed bodies are pruned after 90 days.
 *
 * @property string $id
 * @property string $kind
 * @property string|null $checkout_request_id
 * @property array<array-key, mixed> $payload
 * @property string|null $ip_address
 * @property string|null $outcome
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['kind', 'checkout_request_id', 'payload', 'ip_address', 'outcome', 'processed_at'])]
class MpesaCallback extends Model
{
    use HasUlids, MassPrunable;

    public const string KIND_STK = 'stk';

    public const string KIND_C2B = 'c2b';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->whereNotNull('processed_at')->where('created_at', '<', now()->subDays(90));
    }

    public function markProcessed(string $outcome): void
    {
        $this->forceFill(['outcome' => $outcome, 'processed_at' => now()])->save();
    }
}
