<?php

declare(strict_types=1);

namespace App\Domain\Fines\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\Models\JournalEntry;
use InvalidArgumentException;

/**
 * A second official approves or rejects a waiver request (SPEC §1, §4).
 *
 * Approving reverses the fine's charge in the ledger (a reversing entry, never an edit) and marks the fine waived, in
 * the same transaction as the decision.
 */
final readonly class DecideFineWaiver
{
    public function __construct(private TwoOfficials $twoOfficials, private LedgerService $ledger) {}

    /**
     * Throws InvalidFine (from the approval step) if the fine stopped being outstanding since the request.
     *
     * @throws ApprovalRefused
     */
    public function handle(Approval $approval, Membership $checker, bool $approve, ?string $note = null): Approval
    {
        if ($approval->action !== ApprovalAction::FineWaiver) {
            throw new InvalidArgumentException("Approval {$approval->getKey()} is not a fine waiver.");
        }

        return $this->twoOfficials->decide($approval, $checker, $approve, $note, function (Approval $approval) use ($checker): void {
            $fine = Fine::query()->lockForUpdate()->whereKey($approval->subject_id)->firstOrFail();

            if (! $fine->isOutstanding()) {
                throw InvalidFine::notOutstanding();
            }

            if ($fine->paid_minor->isPositive()) {
                throw InvalidFine::partlyPaid();
            }

            /** @var JournalEntry $charge */
            $charge = $fine->journalEntry()->firstOrFail();
            $reversal = $this->ledger->reverse($charge, "fine waived: {$approval->reason}", $checker->user_id);

            $fine->forceFill([
                'status' => FineStatus::Waived,
                'waiver_entry_id' => $reversal->getKey(),
                'waived_at' => now(),
            ])->save();
        });
    }
}
