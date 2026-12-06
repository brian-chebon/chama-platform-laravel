<?php

declare(strict_types=1);

namespace App\Domain\Ai\Enums;

/**
 * How a Claude request ended, read from its stop reason before anything else (SPEC §20).
 */
enum AiOutcome: string
{
    /** It finished: the content is complete. */
    case Answered = 'answered';

    /** The model (and any fallback) declined: there is no content to use. */
    case Refused = 'refused';

    /** It ran out of tokens: the content is cut off, so it isn't used. */
    case Truncated = 'truncated';

    /** It finished, but the answer doesn't have the shape asked for. */
    case Invalid = 'invalid';
}
