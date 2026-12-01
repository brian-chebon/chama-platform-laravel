<?php

declare(strict_types=1);

namespace App\Domain\Sync;

/**
 * What happened to one pushed mutation (SPEC §14). `duplicate` is never stored: it is the answer to a repeated key
 * whose first result was `applied`.
 */
enum MutationStatus: string
{
    case Applied = 'applied';
    case Duplicate = 'duplicate';
    case Rejected = 'rejected';
}
