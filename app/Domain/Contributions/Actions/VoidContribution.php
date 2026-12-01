<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Actions;

use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\Models\JournalEntry;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a contribution recorded by mistake: the journal entry is reversed and the row is kept, marked void.
 */
final readonly class VoidContribution
{
    public function __construct(private LedgerService $ledger) {}

    public function handle(Contribution $contribution, string $reason, ?Membership $voidedBy = null): Contribution
    {
        if ($contribution->isVoided()) {
            throw InvalidContribution::alreadyVoided();
        }

        return DB::transaction(function () use ($contribution, $reason, $voidedBy): Contribution {
            $entry = JournalEntry::query()->findOrFail($contribution->journal_entry_id);
            $this->ledger->reverse($entry, $reason, $voidedBy?->user_id);

            $contribution->forceFill([
                'voided_at' => now(),
                'voided_by' => $voidedBy?->getKey(),
                'void_reason' => $reason,
            ])->save();

            return $contribution;
        });
    }
}
