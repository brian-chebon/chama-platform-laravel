<?php

declare(strict_types=1);

namespace App\Domain\Ai\Data;

/**
 * One request's result from a Message Batch: the reply when the request ran (answered, refused or cut off), or why it
 * didn't (errored, expired, canceled), in which case nothing was billed.
 */
final readonly class BatchResult
{
    /**
     * @param  AiReply<string>|null  $reply
     */
    public function __construct(
        public ?AiReply $reply,
        public ?string $error = null,
    ) {}
}
