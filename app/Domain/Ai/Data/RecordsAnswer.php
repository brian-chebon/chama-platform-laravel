<?php

declare(strict_types=1);

namespace App\Domain\Ai\Data;

/**
 * Claude's answer from the records (SPEC §20a): the text, and the passages it quoted, each pointing at a source by its
 * place in AskInput::$sources.
 */
final readonly class RecordsAnswer
{
    /**
     * @param  list<array{source: int, cited_text: string}>  $citations
     */
    public function __construct(
        public string $text,
        public array $citations,
    ) {}
}
