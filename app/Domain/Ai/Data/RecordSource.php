<?php

declare(strict_types=1);

namespace App\Domain\Ai\Data;

/**
 * One of the group's records sent with a question (SPEC §20a): a document version or a meeting's published minutes.
 * Its place in the list is the `document_index` Claude cites it by.
 */
final readonly class RecordSource
{
    public const string DOCUMENT = 'document';

    public const string MINUTES = 'minutes';

    public function __construct(
        public string $kind,
        public string $id,
        public string $title,
        public string $text,
    ) {}
}
