<?php

declare(strict_types=1);

namespace App\Domain\Sync\Exceptions;

use RuntimeException;

/**
 * The app's cursor is older than the pruned part of the change log, so it can't be brought up to date: it must drop
 * its copy and pull again from the start (SPEC §14). The API answers 410 with the code `sync_reset_required`.
 */
final class SyncCursorExpired extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This copy is too old to update. Pull again from the start.');
    }
}
