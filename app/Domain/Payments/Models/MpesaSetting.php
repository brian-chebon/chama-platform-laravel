<?php

declare(strict_types=1);

namespace App\Domain\Payments\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Payments\Enums\MpesaKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A group's own paybill or till (SPEC §2). The money goes straight to it: the platform records and reconciles, it never
 * holds funds. The passkey and the Daraja app's key and secret are encrypted at rest and hidden from serialisation.
 *
 * @property string $id
 * @property string $group_id
 * @property MpesaKind $kind
 * @property string $shortcode
 * @property string|null $till_number
 * @property string $passkey
 * @property string $consumer_key
 * @property string $consumer_secret
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['kind', 'shortcode', 'till_number', 'passkey', 'consumer_key', 'consumer_secret'])]
#[Hidden(['passkey', 'consumer_key', 'consumer_secret'])]
class MpesaSetting extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MpesaKind::class,
            'passkey' => 'encrypted',
            'consumer_key' => 'encrypted',
            'consumer_secret' => 'encrypted',
        ];
    }
}
