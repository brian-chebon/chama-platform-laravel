<?php

declare(strict_types=1);

namespace App\Domain\MerryGoRound\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\MerryGoRound\Enums\CycleStatus;
use App\Domain\MerryGoRound\Enums\SlotStatus;
use App\Domain\MerryGoRound\Exceptions\InvalidMerryGoRound;
use App\Domain\MerryGoRound\Models\MgrCycle;
use App\Domain\MerryGoRound\Models\MgrSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Paying a member their round (SPEC §8): one official asks, a different one approves (ADR 0009), and neither is the
 * member being paid. Skipping a slot (a member who left) needs one official and a reason.
 *
 * The payout debits the recipient's line of the merry-go-round pot (2100) and credits the paybill or cash (SPEC §4), so
 * each member's pot line goes negative when they take their round and comes back to zero as they keep contributing.
 */
final readonly class PayOutSlot
{
    public function __construct(
        private TwoOfficials $twoOfficials,
        private LedgerService $ledger,
        private CurrentGroup $currentGroup,
    ) {}

    /**
     * @throws InvalidMerryGoRound
     * @throws ApprovalRefused
     */
    public function request(MgrSlot $slot, Membership $maker, string $reason): Approval
    {
        return DB::transaction(function () use ($slot, $maker, $reason): Approval {
            $locked = MgrSlot::query()->lockForUpdate()->whereKey($slot->getKey())->firstOrFail();

            if ($locked->status !== SlotStatus::Pending) {
                throw InvalidMerryGoRound::because(__('This place has already been paid out or skipped.'));
            }

            if ($locked->member_id === $maker->getKey()) {
                throw InvalidMerryGoRound::because(__('The member being paid can\'t ask for their own payout.'));
            }

            return $this->twoOfficials->request($locked, ApprovalAction::MgrPayout, $maker, $reason);
        });
    }

    /**
     * @throws InvalidMerryGoRound
     * @throws ApprovalRefused
     */
    public function decide(Approval $approval, Membership $checker, bool $approve, PaymentMethod $method, CarbonImmutable $paidOn, ?string $note = null): Approval
    {
        if ($approval->action !== ApprovalAction::MgrPayout) {
            throw new InvalidArgumentException("Approval {$approval->getKey()} isn't a merry-go-round payout.");
        }

        $today = CarbonImmutable::now($this->currentGroup->get()->timezone)->toDateString();

        if ($paidOn->toDateString() > $today) {
            throw InvalidMerryGoRound::because(__('That date is in the future.'));
        }

        return DB::transaction(function () use ($approval, $checker, $approve, $method, $paidOn, $note): Approval {
            $slot = MgrSlot::query()->with('member')->lockForUpdate()->whereKey($approval->subject_id)->firstOrFail();

            if ($slot->member_id === $checker->getKey()) {
                throw InvalidMerryGoRound::because(__('The member being paid can\'t approve their own payout.'));
            }

            return $this->twoOfficials->decide($approval, $checker, $approve, $note, function () use ($slot, $checker, $method, $paidOn): void {
                if ($slot->status !== SlotStatus::Pending) {
                    throw InvalidMerryGoRound::because(__('This place has already been paid out or skipped.'));
                }

                if ($paidOn->toDateString() < $slot->payout_on->toDateString()) {
                    throw InvalidMerryGoRound::because(__('This round is due on :date.', ['date' => $slot->payout_on->toDateString()]));
                }

                $pot = $this->ledger->balance(AccountCode::MerryGoRoundPot);

                if ($pot->lessThan($slot->amount_minor)) {
                    throw InvalidMerryGoRound::because(__('The pot holds :pot, less than the :amount round.', ['pot' => $pot->format(), 'amount' => $slot->amount_minor->format()]));
                }

                $entry = $this->ledger->post(new EntryData(
                    type: EntryType::MerryGoRoundPayout,
                    description: "Merry-go-round round to member {$slot->member->member_no}",
                    lines: [
                        LineData::debit(AccountCode::MerryGoRoundPot, $slot->amount_minor, $slot->member),
                        LineData::credit($method->receivingAccount(), $slot->amount_minor),
                    ],
                    effectiveDate: $paidOn,
                    idempotencyKey: "mgr-payout:{$slot->getKey()}",
                    source: $slot,
                    createdBy: $checker->user_id,
                ));

                $slot->forceFill([
                    'status' => SlotStatus::PaidOut,
                    'paid_out_on' => $paidOn->toDateString(),
                    'payout_entry_id' => $entry->getKey(),
                ])->save();

                $this->completeIfDone($slot->cycle_id);
            });
        });
    }

    /**
     * @throws InvalidMerryGoRound
     */
    public function skip(MgrSlot $slot, Membership $official, string $reason): MgrSlot
    {
        $reason = trim($reason);

        if (! $official->isOfficial() || ! $official->isActive()) {
            throw InvalidMerryGoRound::because(__('Only an official can skip a place.'));
        }

        if ($reason === '') {
            throw InvalidMerryGoRound::because(__('Say why the place is skipped.'));
        }

        return DB::transaction(function () use ($slot, $reason): MgrSlot {
            $locked = MgrSlot::query()->lockForUpdate()->whereKey($slot->getKey())->firstOrFail();

            if ($locked->status !== SlotStatus::Pending) {
                throw InvalidMerryGoRound::because(__('This place has already been paid out or skipped.'));
            }

            $locked->forceFill(['status' => SlotStatus::Skipped, 'skip_reason' => $reason])->save();
            $this->completeIfDone($locked->cycle_id);

            return $locked;
        });
    }

    private function completeIfDone(string $cycleId): void
    {
        $open = MgrSlot::query()->where('cycle_id', $cycleId)->where('status', SlotStatus::Pending)->exists();

        if (! $open) {
            MgrCycle::query()->whereKey($cycleId)->update(['status' => CycleStatus::Completed]);
        }
    }
}
