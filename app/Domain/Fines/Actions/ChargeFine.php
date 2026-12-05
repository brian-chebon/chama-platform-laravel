<?php

declare(strict_types=1);

namespace App\Domain\Fines\Actions;

use App\Domain\Contributions\Models\ContributionPeriod;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Notifications\Messages\FineCharged;
use App\Domain\Notifications\Notifier;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Charges a fine and posts it (SPEC §4): debit the member's fines receivable, credit fines income.
 *
 * An official charges one by hand with a reason; the scheduler charges one under a rule for a period, and closing a
 * meeting under a rule for that meeting. Those are unique per rule, member and period or meeting, so two runs at once
 * can't charge them twice.
 */
final readonly class ChargeFine
{
    public function __construct(private LedgerService $ledger, private CurrentGroup $currentGroup, private Notifier $notifier) {}

    /**
     * @throws InvalidFine
     */
    public function handle(
        Membership $member,
        Money $amount,
        string $reason,
        CarbonImmutable $chargedOn,
        ?Membership $chargedBy = null,
        ?FineRule $rule = null,
        ?ContributionPeriod $period = null,
        ?Meeting $meeting = null,
    ): Fine {
        $reason = trim($reason);
        $this->check($member, $amount, $reason, $chargedOn);

        try {
            return DB::transaction(function () use ($member, $amount, $reason, $chargedOn, $chargedBy, $rule, $period, $meeting): Fine {
                $fine = Fine::query()->create([
                    'member_id' => $member->getKey(),
                    'rule_id' => $rule?->getKey(),
                    'period_id' => $period?->getKey(),
                    'meeting_id' => $meeting?->getKey(),
                    'reason' => $reason,
                    'amount_minor' => $amount,
                    'paid_minor' => Money::zero(),
                    'status' => FineStatus::Outstanding,
                    'charged_on' => $chargedOn->toDateString(),
                    'charged_by' => $chargedBy?->getKey(),
                ]);

                $entry = $this->ledger->post(new EntryData(
                    type: EntryType::FineCharged,
                    description: "Fine for member {$member->member_no}: {$reason}",
                    lines: [
                        LineData::debit(AccountCode::FinesReceivable, $amount, $member),
                        LineData::credit(AccountCode::FinesIncome, $amount),
                    ],
                    effectiveDate: $chargedOn,
                    idempotencyKey: "fine:{$fine->getKey()}",
                    source: $fine,
                    createdBy: $chargedBy?->user_id,
                ));

                $fine->journal_entry_id = $entry->getKey();
                $fine->save();

                $group = $this->currentGroup->get();
                $this->notifier->send($member->user, new FineCharged($group->id, $group->name, $amount->format(), $reason));

                return $fine;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Another run charged this rule, member and period (or meeting) first.
            return match (true) {
                $rule instanceof FineRule && $period instanceof ContributionPeriod => Fine::query()->where('rule_id', $rule->getKey())->where('member_id', $member->getKey())->where('period_id', $period->getKey())->firstOrFail(),
                $rule instanceof FineRule && $meeting instanceof Meeting => Fine::query()->where('rule_id', $rule->getKey())->where('member_id', $member->getKey())->where('meeting_id', $meeting->getKey())->firstOrFail(),
                default => throw $e,
            };
        }
    }

    private function check(Membership $member, Money $amount, string $reason, CarbonImmutable $chargedOn): void
    {
        if (! $amount->isPositive()) {
            throw InvalidFine::notPositive();
        }

        if ($reason === '') {
            throw InvalidFine::reasonMissing();
        }

        // A suspended member still owes their contributions (ContributionArrears), so they can still be fined.
        if (! in_array($member->status, [MembershipStatus::Active, MembershipStatus::Suspended], true)) {
            throw InvalidFine::inactiveMember($member->member_no);
        }

        $today = CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();

        if ($chargedOn->startOfDay()->gt($today)) {
            throw InvalidFine::futureDate();
        }
    }
}
