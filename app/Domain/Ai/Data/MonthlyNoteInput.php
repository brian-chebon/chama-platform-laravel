<?php

declare(strict_types=1);

namespace App\Domain\Ai\Data;

/**
 * What a member's monthly note is written from (SPEC §20c): the figures from the books, already worked out and
 * formatted, so the AI only puts them into words.
 */
final readonly class MonthlyNoteInput
{
    /**
     * @param  string  $month  e.g. "November 2026"
     * @param  string  $locale  the member's language: en or sw
     * @param  list<string>  $facts  one line per figure, in English
     */
    public function __construct(
        public string $groupName,
        public string $firstName,
        public string $month,
        public string $locale,
        public array $facts,
    ) {}
}
