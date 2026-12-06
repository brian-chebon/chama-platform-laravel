<?php

declare(strict_types=1);

namespace App\Domain\Ai\Data;

use App\Domain\Ai\Enums\AiOutcome;

/**
 * A Claude answer: the outcome first, then the content (only for an answer), and always the usage, which is logged
 * whatever the outcome since it is billed whatever the outcome.
 *
 * @template TContent
 */
final readonly class AiReply
{
    /**
     * @param  TContent|null  $content
     */
    public function __construct(
        public AiOutcome $outcome,
        public mixed $content,
        public AiUsageData $usage,
        public ?string $refusalCategory = null,
    ) {}
}
