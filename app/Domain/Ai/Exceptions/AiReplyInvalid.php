<?php

declare(strict_types=1);

namespace App\Domain\Ai\Exceptions;

use RuntimeException;

/**
 * An answer that doesn't have the shape asked for. Structured outputs make this rare from the API itself; it guards
 * stored answers and the fake.
 */
final class AiReplyInvalid extends RuntimeException
{
    public static function shape(string $what): self
    {
        return new self("The AI answer has no valid {$what}.");
    }

    public static function notJson(): self
    {
        return new self('The AI answer is not JSON.');
    }
}
