<?php

declare(strict_types=1);

namespace App\Domain\Fines\Models;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money received against a fine (SPEC §6): Dr cash or M-Pesa, Cr the member's fines receivable.
 *
 * @property string $id
 * @property string $group_id
 * @property string $fine_id
 * @property Money $amount_minor
 * @property PaymentMethod $method
 * @property Carbon $received_on
 * @property string $journal_entry_id
 * @property string|null $recorded_by
 * @property string|null $idempotency_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Fine $fine
 */
#[Fillable(['fine_id', 'amount_minor', 'method', 'received_on', 'journal_entry_id', 'recorded_by', 'idempotency_key'])]
class FinePayment extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => MoneyCast::class,
            'method' => PaymentMethod::class,
            'received_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Fine, $this>
     */
    public function fine(): BelongsTo
    {
        return $this->belongsTo(Fine::class);
    }
}
