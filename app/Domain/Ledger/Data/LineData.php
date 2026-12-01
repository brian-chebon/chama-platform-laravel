<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Data;

use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Shared\Money;

/**
 * One line of a posting before it is written. Build lines with debit() and credit().
 */
final readonly class LineData
{
    private function __construct(
        public AccountCode $account,
        public int $debitMinor,
        public int $creditMinor,
        public ?string $memberId,
        public ?string $memo,
    ) {}

    public static function debit(AccountCode $account, Money $amount, ?Membership $member = null, ?string $memo = null): self
    {
        return new self($account, $amount->minor, 0, $member?->getKey(), $memo);
    }

    public static function credit(AccountCode $account, Money $amount, ?Membership $member = null, ?string $memo = null): self
    {
        return new self($account, 0, $amount->minor, $member?->getKey(), $memo);
    }

    /**
     * The same line on the other side, for reversing entries.
     */
    public function flipped(): self
    {
        return new self($this->account, $this->creditMinor, $this->debitMinor, $this->memberId, $this->memo);
    }
}
