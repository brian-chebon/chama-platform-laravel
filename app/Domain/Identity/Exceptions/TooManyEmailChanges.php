<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

/**
 * The person has asked for as many confirmation links as the hour allows (SPEC §12).
 */
final class TooManyEmailChanges extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many email changes. Try again in :minutes minutes.');
    }

    public function minutes(): int
    {
        return max(1, (int) ceil($this->retryAfterSeconds / 60));
    }
}
