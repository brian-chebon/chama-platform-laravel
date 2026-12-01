<?php

declare(strict_types=1);

namespace App\Domain\Sync\Exceptions;

use RuntimeException;

/**
 * A pushed mutation the server won't apply. The code is for the app; the message is shown to the treasurer.
 */
final class RejectedMutation extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
