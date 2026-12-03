<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use RuntimeException;

final class InvalidCallback extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self("Not an M-Pesa Express callback: {$reason}");
    }
}
