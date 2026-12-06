<?php

declare(strict_types=1);

namespace App\Domain\Documents\Enums;

/**
 * Whether a document's text could be read for the AI (SPEC §20): being read, read, or not readable (a scanned PDF has
 * pictures of pages, not text).
 */
enum TextStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Unreadable = 'unreadable';
}
