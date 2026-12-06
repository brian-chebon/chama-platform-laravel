<?php

declare(strict_types=1);

namespace App\Domain\Ai\Data;

/**
 * A member's question and the group's records to answer it from (SPEC §20a).
 */
final readonly class AskInput
{
    /**
     * @param  list<RecordSource>  $sources  documents first, then minutes from oldest to newest, so the prefix caches
     */
    public function __construct(
        public string $groupName,
        public string $question,
        public array $sources,
    ) {}
}
