<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Actions;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Events\ContributionRecorded;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Notifications\Notifier;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Records a member's contribution and posts it (SPEC §4): debit cash or M-Pesa, credit the schedule's account.
 *
 * The idempotency key comes from the caller, such as the app's offline mutation ID or an M-Pesa receipt, so a retried
 * request returns the first contribution instead of counting the money twice.
 *
 * With $fromSuspense the money is already in the books, in 2900 (unallocated receipts): allocating it debits 2900
 * instead of M-Pesa or cash, so it isn't counted as received twice (SPEC §4, ADR 0010).
 */
final readonly class RecordContribution
{
    public function __construct(private LedgerService $ledger, private CurrentGroup $currentGroup, private Notifier $notifier) {}

    public function handle(
        Membership $member,
        ContributionSchedule $schedule,
        Money $amount,
        PaymentMethod $method,
        CarbonImmutable $receivedOn,
        ?Membership $recordedBy = null,
        ?string $idempotencyKey = null,
        bool $fromSuspense = false,
    ): Contribution {
        if ($idempotencyKey !== null && ($existing = $this->replay($idempotencyKey, $member, $schedule, $amount)) instanceof Contribution) {
            return $existing;
        }

        $this->check($member, $schedule, $amount, $receivedOn);

        try {
            return $this->record($member, $schedule, $amount, $method, $receivedOn, $recordedBy, $idempotencyKey, $fromSuspense);
        } catch (UniqueConstraintViolationException $e) {
            // Two requests with the same key raced; the other one won.
            return ($idempotencyKey !== null ? $this->replay($idempotencyKey, $member, $schedule, $amount) : null) ?? throw $e;
        }
    }

    private function record(
        Membership $member,
        ContributionSchedule $schedule,
        Money $amount,
        PaymentMethod $method,
        CarbonImmutable $receivedOn,
        ?Membership $recordedBy,
        ?string $idempotencyKey,
        bool $fromSuspense,
    ): Contribution {
        return DB::transaction(function () use ($member, $schedule, $amount, $method, $receivedOn, $recordedBy, $idempotencyKey, $fromSuspense) {
            $contribution = Contribution::query()->create([
                'schedule_id' => $schedule->getKey(),
                'member_id' => $member->getKey(),
                'amount_minor' => $amount,
                'method' => $method,
                'received_on' => $receivedOn->toDateString(),
                'recorded_by' => $recordedBy?->getKey(),
                'idempotency_key' => $idempotencyKey,
            ]);

            $account = $schedule->account();
            $entry = $this->ledger->post(new EntryData(
                type: $fromSuspense ? EntryType::ReceiptAllocated : EntryType::Contribution,
                description: "{$schedule->name}: member {$member->member_no} ({$method->value})".($fromSuspense ? ', allocated from unallocated receipts' : ''),
                lines: [
                    LineData::debit($fromSuspense ? AccountCode::UnallocatedReceipts : $method->receivingAccount(), $amount),
                    LineData::credit($account, $amount, $account->hasMemberSubledger() ? $member : null),
                ],
                effectiveDate: $receivedOn,
                idempotencyKey: "contribution:{$contribution->getKey()}",
                source: $contribution,
                createdBy: $recordedBy?->user_id,
            ));

            $contribution->journal_entry_id = $entry->getKey();
            $contribution->save();
            $this->notifier->live(new ContributionRecorded($contribution));

            return $contribution;
        });
    }

    private function replay(string $key, Membership $member, ContributionSchedule $schedule, Money $amount): ?Contribution
    {
        $existing = Contribution::query()->where('idempotency_key', $key)->first();

        if ($existing === null) {
            return null;
        }

        $same = $existing->member_id === $member->getKey()
            && $existing->schedule_id === $schedule->getKey()
            && $existing->amount_minor->equals($amount);

        return $same ? $existing : throw InvalidContribution::idempotencyConflict($key);
    }

    private function check(Membership $member, ContributionSchedule $schedule, Money $amount, CarbonImmutable $receivedOn): void
    {
        if (! $amount->isPositive()) {
            throw InvalidContribution::notPositive();
        }

        if (! $member->isActive()) {
            throw InvalidContribution::inactiveMember($member->member_no);
        }

        if (! $schedule->active) {
            throw InvalidContribution::inactiveSchedule($schedule->name);
        }

        $today = CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();

        if ($receivedOn->startOfDay()->gt($today)) {
            throw InvalidContribution::futureDate();
        }
    }
}
