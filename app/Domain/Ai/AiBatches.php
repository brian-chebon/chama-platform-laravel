<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Ai\Data\BatchResult;
use App\Domain\Ai\Data\MonthlyNoteInput;

/**
 * Requests that can wait, sent together at half the price through the Message Batches API (SPEC §20c, ADR 0016).
 * Results come back in any order, keyed by the id each request was sent with.
 */
interface AiBatches
{
    /**
     * Sends one monthly note request per member, as one batch.
     *
     * @param  array<string, MonthlyNoteInput>  $notes  keyed by the id to match each result by (the note's id)
     * @return string the batch's id at the provider
     */
    public function submitMonthlyNotes(array $notes): string;

    /**
     * The batch's results once it has ended, keyed by the ids they were sent with; null while it is still processing.
     *
     * @return array<string, BatchResult>|null
     */
    public function monthlyNoteResults(string $batchId): ?array;
}
