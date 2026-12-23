<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\Exceptions\InvalidPosting;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\Balance;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only way money gets into the ledger (CLAUDE.md rule 3).
 *
 * Every posting is one journal entry with two or more lines whose debits equal its credits. It is written in one
 * database transaction together with the balances projection, and never changed afterwards: mistakes are corrected with
 * reverse().
 */
final readonly class LedgerService
{
    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * Posts an entry for the current group and returns it with its lines.
     *
     * Posting the same idempotency key again returns the original entry, as long as the type and total match.
     *
     * @throws InvalidPosting when the entry breaks a rule; nothing is written
     */
    public function post(EntryData $data): JournalEntry
    {
        $group = $this->currentGroup->get();
        $this->checkShape($data);

        return DB::transaction(function () use ($data, $group): JournalEntry {
            // One posting at a time per group, so balance rows and idempotency checks can't race.
            Group::query()->whereKey($group->getKey())->lockForUpdate()->first();

            if ($data->idempotencyKey !== null) {
                $existing = JournalEntry::query()->with('lines.account')->where('idempotency_key', $data->idempotencyKey)->first();

                if ($existing !== null) {
                    if ($existing->type !== $data->type || $this->fingerprint($existing) !== $this->fingerprintOf($data)) {
                        throw InvalidPosting::idempotencyConflict($data->idempotencyKey);
                    }

                    return $existing;
                }
            }

            $accounts = $this->resolveAccounts($data);

            $entry = JournalEntry::query()->create([
                'posted_at' => now(),
                'effective_date' => $data->effectiveDate ?? CarbonImmutable::now($group->timezone)->startOfDay(),
                'type' => $data->type,
                'description' => $data->description,
                'source_type' => $data->source?->getMorphClass(),
                'source_id' => $data->source?->getKey(),
                'reversal_of_id' => $data->reversalOfId,
                'created_by' => $data->createdBy,
                'idempotency_key' => $data->idempotencyKey,
            ]);

            $lines = new Collection;
            $deltas = [];

            foreach ($data->lines as $line) {
                $account = $accounts->get($line->account->value) ?? throw InvalidPosting::unknownAccount($line->account->value);

                $lines->push(JournalLine::query()->create([
                    'journal_entry_id' => $entry->getKey(),
                    'account_id' => $account->getKey(),
                    'member_id' => $line->memberId,
                    'debit_minor' => $line->debitMinor,
                    'credit_minor' => $line->creditMinor,
                    'memo' => $line->memo,
                ]));

                $key = $account->getKey().'|'.($line->memberId ?? '');
                $deltas[$key] = ($deltas[$key] ?? 0) + $line->debitMinor - $line->creditMinor;
            }

            foreach ($deltas as $key => $delta) {
                [$accountId, $memberKey] = explode('|', $key);
                $this->applyToBalance($accountId, $memberKey, $delta);
            }

            return $entry->setRelation('lines', $lines);
        });
    }

    /**
     * Posts the mirror image of $entry, linked to it by reversal_of_id. An entry can be reversed once.
     */
    public function reverse(JournalEntry $entry, string $reason, ?int $createdBy = null): JournalEntry
    {
        if ($entry->type === EntryType::Reversal) {
            throw InvalidPosting::cannotReverseReversal($entry->getKey());
        }

        if ($entry->reversedBy()->exists()) {
            throw InvalidPosting::alreadyReversed($entry->getKey());
        }

        $entry->loadMissing(['lines.account', 'lines.member']);

        $lines = array_values($entry->lines->map(function (JournalLine $line): LineData {
            $code = AccountCode::from($line->account->code);
            $amount = Money::ofMinor($line->debit_minor + $line->credit_minor);
            $member = $line->member;

            return $line->debit_minor > 0
                ? LineData::credit($code, $amount, $member, $line->memo)
                : LineData::debit($code, $amount, $member, $line->memo);
        })->all());

        return $this->post(new EntryData(
            type: EntryType::Reversal,
            description: "Reversal: {$reason}",
            lines: $lines,
            idempotencyKey: "reversal:{$entry->getKey()}",
            source: $entry,
            createdBy: $createdBy,
            reversalOfId: $entry->getKey(),
        ));
    }

    /**
     * The balance a person expects to see: positive savings, positive loan balance, and so on.
     */
    public function balance(AccountCode $code, ?Membership $member = null): Money
    {
        $query = Balance::query()->whereHas('account', fn ($q) => $q->where('code', $code->value));

        if ($member instanceof Membership) {
            $query->where('member_id', $member->getKey());
        }

        return Money::ofMinor((int) $query->sum('balance_minor') * $code->type()->sign());
    }

    /**
     * The lines of a stored entry as sorted "account|member|debit|credit" strings, to compare with a replayed posting.
     */
    private function fingerprint(JournalEntry $entry): string
    {
        $lines = $entry->lines
            ->map(fn (JournalLine $l): string => "{$l->account->code}|{$l->member_id}|{$l->debit_minor}|{$l->credit_minor}")
            ->sort()
            ->values()
            ->all();

        return implode(';', $lines);
    }

    private function fingerprintOf(EntryData $data): string
    {
        $lines = array_map(
            fn (LineData $l): string => "{$l->account->value}|{$l->memberId}|{$l->debitMinor}|{$l->creditMinor}",
            $data->lines,
        );
        sort($lines);

        return implode(';', $lines);
    }

    /**
     * Checks the parts of the entry that need no database, and returns its total.
     */
    private function checkShape(EntryData $data): int
    {
        if (count($data->lines) < 2) {
            throw InvalidPosting::tooFewLines();
        }

        $debits = 0;
        $credits = 0;

        foreach ($data->lines as $index => $line) {
            $oneSided = ($line->debitMinor > 0 && $line->creditMinor === 0)
                || ($line->creditMinor > 0 && $line->debitMinor === 0);

            if (! $oneSided) {
                throw InvalidPosting::lineSides($index);
            }

            $debits += $line->debitMinor;
            $credits += $line->creditMinor;
        }

        if ($debits !== $credits) {
            throw InvalidPosting::unbalanced($debits, $credits);
        }

        return $debits;
    }

    /**
     * Loads the accounts the lines use and checks the member rules.
     *
     * @return Collection<string, Account> keyed by account code
     */
    private function resolveAccounts(EntryData $data): Collection
    {
        $codes = array_values(array_unique(array_map(fn (LineData $line): string => $line->account->value, $data->lines)));
        /** @var Collection<string, Account> $accounts */
        $accounts = Account::query()->whereIn('code', $codes)->get()->keyBy('code');

        $memberIds = array_values(array_unique(array_filter(array_map(fn (LineData $line): ?string => $line->memberId, $data->lines))));
        $knownMembers = Membership::query()->whereKey($memberIds)->pluck('id')->all();

        foreach ($data->lines as $line) {
            $account = $accounts->get($line->account->value) ?? throw InvalidPosting::unknownAccount($line->account->value);

            if ($account->has_member_subledger && $line->memberId === null) {
                throw InvalidPosting::memberRequired($account->code);
            }

            if (! $account->has_member_subledger && $line->memberId !== null) {
                throw InvalidPosting::memberNotAllowed($account->code);
            }

            if ($line->memberId !== null && ! in_array($line->memberId, $knownMembers, true)) {
                throw InvalidPosting::unknownMember($line->memberId);
            }
        }

        return $accounts;
    }

    private function applyToBalance(string $accountId, string $memberKey, int $delta): void
    {
        $balance = Balance::query()
            ->where('account_id', $accountId)
            ->where('member_key', $memberKey)
            ->first();

        if ($balance === null) {
            Balance::query()->create([
                'account_id' => $accountId,
                'member_id' => $memberKey === '' ? null : $memberKey,
                'member_key' => $memberKey,
                'balance_minor' => $delta,
            ]);

            return;
        }

        $balance->increment('balance_minor', $delta);
    }
}
