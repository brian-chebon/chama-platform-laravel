<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use RuntimeException;

/**
 * The phone has had as many codes as the window allows (SPEC §11).
 */
final class TooManyOtpRequests extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct("Too many sign-in codes for this number. Try again in {$retryAfterSeconds} seconds.");
    }
}
