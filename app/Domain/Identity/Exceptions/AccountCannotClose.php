<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

final class AccountCannotClose extends RuntimeException
{
    public static function loanOutstanding(string $group): self
    {
        return new self(__('You still owe on a loan in :group. Repay it, or ask the treasurer, before closing your account.', ['group' => $group]));
    }

    public static function stillOfficial(string $group): self
    {
        return new self(__('You are an official of :group. Hand the role to another member before closing your account.', ['group' => $group]));
    }
}
