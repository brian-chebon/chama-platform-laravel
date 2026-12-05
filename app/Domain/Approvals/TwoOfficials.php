<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Notifications\Messages\ApprovalNeeded;
use App\Domain\Notifications\Notifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The maker-checker rule (SPEC §1, CLAUDE.md rule 5): one official asks, a different official decides.
 *
 * Every two-official action (fine waivers now; loans, payouts and allocations later) goes through here, so the rule is
 * written once. The database holds it too: approvals.checker_id can never equal maker_id (ADR 0009).
 */
final readonly class TwoOfficials
{
    public function __construct(private Notifier $notifier, private CurrentGroup $currentGroup) {}

    /**
     * Records $maker's request to do $action to $subject.
     *
     * Call it inside a transaction that has locked $subject's row, so two officials can't open the same request at
     * once. $details holds what the maker proposed (an allocation's member and schedule, say), so the checker decides
     * on exactly that.
     *
     * @param  array<string, string>  $details
     *
     * @throws ApprovalRefused
     */
    public function request(Model $subject, ApprovalAction $action, Membership $maker, string $reason, array $details = []): Approval
    {
        $this->mustBeActingOfficial($maker);
        $reason = trim($reason);

        if ($reason === '') {
            throw ApprovalRefused::reasonMissing();
        }

        $open = Approval::query()
            ->where('action', $action)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('status', ApprovalStatus::Pending)
            ->exists();

        if ($open) {
            throw ApprovalRefused::alreadyRequested();
        }

        $approval = Approval::query()->create([
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'maker_id' => $maker->getKey(),
            'reason' => $reason,
            'details' => $details === [] ? null : $details,
            'status' => ApprovalStatus::Pending,
        ]);

        // Tell the officials who can decide it: the active ones other than the maker.
        $group = $this->currentGroup->get();
        $checkers = Membership::query()->with('user')->active()->whereKeyNot($maker->getKey())->get()->filter->isOfficial();
        $this->notifier->send($checkers->map->user, new ApprovalNeeded($group->id, $group->name, $maker->user->name, $action, $reason));

        return $approval;
    }

    /**
     * Approves or rejects a pending request as $checker. On approval, $whenApproved does the approved thing in the same
     * transaction, so the decision and its effect are saved together or not at all.
     *
     * @param  callable(Approval): void  $whenApproved
     *
     * @throws ApprovalRefused
     */
    public function decide(Approval $approval, Membership $checker, bool $approve, ?string $note, callable $whenApproved): Approval
    {
        return DB::transaction(function () use ($approval, $checker, $approve, $note, $whenApproved): Approval {
            $locked = Approval::query()->lockForUpdate()->whereKey($approval->getKey())->firstOrFail();

            if (! $locked->isPending()) {
                throw ApprovalRefused::alreadyDecided();
            }

            $this->mustBeActingOfficial($checker);

            if ($checker->getKey() === $locked->maker_id) {
                throw ApprovalRefused::ownRequest();
            }

            if ($approve) {
                $whenApproved($locked);
            }

            $note = $note === null ? null : trim($note);
            $locked->forceFill([
                'status' => $approve ? ApprovalStatus::Approved : ApprovalStatus::Rejected,
                'checker_id' => $checker->getKey(),
                'decision_note' => $note === '' ? null : $note,
                'decided_at' => now(),
            ])->save();

            return $locked;
        });
    }

    private function mustBeActingOfficial(Membership $official): void
    {
        if (! $official->isOfficial() || ! $official->isActive()) {
            throw ApprovalRefused::notOfficial();
        }
    }
}
