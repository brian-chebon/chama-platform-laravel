<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\AccountType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $group_id
 * @property string $code
 * @property string $name
 * @property AccountType $type
 * @property bool $has_member_subledger
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['group_id', 'code', 'name', 'type', 'has_member_subledger'])]
class Account extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'has_member_subledger' => 'boolean',
        ];
    }

    public function codeEnum(): ?AccountCode
    {
        return AccountCode::tryFrom($this->code);
    }
}
