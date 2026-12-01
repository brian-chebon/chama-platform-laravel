<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The running balance of one account, or of one member within an account: a projection of the journal lines.
 *
 * Updated in the same transaction as each posting; `php artisan ledger:verify` rebuilds it from the lines and reports
 * drift. balance_minor is debit minus credit. member_key is the member ID, or '' for the account-level row, so the
 * unique index works on every database (a nullable column would let duplicate NULL rows in).
 *
 * @property string $id
 * @property string $group_id
 * @property string $account_id
 * @property string|null $member_id
 * @property string $member_key
 * @property int $balance_minor
 * @property Carbon|null $updated_at
 * @property-read Account $account
 * @property-read Membership|null $member
 */
#[Fillable(['group_id', 'account_id', 'member_id', 'member_key', 'balance_minor'])]
class Balance extends Model
{
    use BelongsToGroup, HasUlids;

    public const CREATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['balance_minor' => 'integer'];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }
}
