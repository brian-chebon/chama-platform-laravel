<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Domain\Ledger\Models\Balance;
use App\Domain\Ledger\Models\JournalLine;
use Illuminate\Support\Facades\DB;

/**
 * Checks the current group's ledger against its own rules, and rebuilds the balances projection from the lines.
 */
final class LedgerVerifier
{
    /**
     * Entries whose lines don't balance, or that have fewer than two lines. Should always be empty.
     *
     * @return list<string> entry IDs
     */
    public function unbalancedEntries(): array
    {
        return array_values(JournalLine::query()
            ->select('journal_entry_id')
            ->groupBy('journal_entry_id')
            ->havingRaw('SUM(debit_minor) <> SUM(credit_minor) OR COUNT(*) < 2')
            ->pluck('journal_entry_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all());
    }

    /**
     * Sum of every line's debit minus credit. Zero when the ledger balances.
     */
    public function trialBalanceMinor(): int
    {
        // Subtract the sums, not the columns: the columns are unsigned, and MySQL refuses a negative unsigned result.
        $net = JournalLine::query()
            ->selectRaw('COALESCE(SUM(debit_minor), 0) - COALESCE(SUM(credit_minor), 0) AS net')
            ->value('net');

        return (int) $net;
    }

    /**
     * Balance rows that disagree with the lines.
     *
     * @return list<array{account_id: string, member_id: string|null, expected: int, actual: int}>
     */
    public function drift(): array
    {
        $expected = $this->expectedBalances();
        $actual = Balance::query()->get()->mapWithKeys(fn (Balance $b): array => [
            $b->account_id.'|'.$b->member_key => $b->balance_minor,
        ])->all();

        $drift = [];

        foreach (array_unique([...array_keys($expected), ...array_keys($actual)]) as $key) {
            $want = $expected[$key] ?? 0;
            $have = $actual[$key] ?? 0;

            if ($want !== $have) {
                [$accountId, $memberKey] = explode('|', (string) $key);
                $drift[] = [
                    'account_id' => $accountId,
                    'member_id' => $memberKey === '' ? null : $memberKey,
                    'expected' => $want,
                    'actual' => $have,
                ];
            }
        }

        return $drift;
    }

    /**
     * Replaces the projection with balances recomputed from the lines. Returns the number of rows written.
     */
    public function rebuild(): int
    {
        return DB::transaction(function (): int {
            Balance::query()->delete();

            $written = 0;

            foreach ($this->expectedBalances() as $key => $balance) {
                [$accountId, $memberKey] = explode('|', $key);

                Balance::query()->create([
                    'account_id' => $accountId,
                    'member_id' => $memberKey === '' ? null : $memberKey,
                    'member_key' => $memberKey,
                    'balance_minor' => $balance,
                ]);
                $written++;
            }

            return $written;
        });
    }

    /**
     * @return array<string, int> keyed by "account_id|member_key"
     */
    private function expectedBalances(): array
    {
        return JournalLine::query()
            ->selectRaw('account_id, member_id, SUM(debit_minor) - SUM(credit_minor) AS net')
            ->groupBy('account_id', 'member_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                $row->account_id.'|'.($row->member_id ?? '') => (int) $row->net,
            ])
            ->all();
    }
}
