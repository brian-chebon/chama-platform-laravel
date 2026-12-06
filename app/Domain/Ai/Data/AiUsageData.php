<?php

declare(strict_types=1);

namespace App\Domain\Ai\Data;

/**
 * What one Claude request used, as the API reported it. `model` is the one that answered: with server-side fallbacks
 * it can differ from the one asked for.
 */
final readonly class AiUsageData
{
    public function __construct(
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $cacheWriteTokens = 0,
        public int $cacheReadTokens = 0,
        public ?string $stopReason = null,
        public ?string $requestId = null,
    ) {}

    /** What counts against the group's monthly cap: cache reads are cheap and are left out. */
    public function billableTokens(): int
    {
        return $this->inputTokens + $this->outputTokens + $this->cacheWriteTokens;
    }
}
