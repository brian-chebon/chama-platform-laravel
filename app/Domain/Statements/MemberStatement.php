<?php

declare(strict_types=1);

namespace App\Domain\Statements;

use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A member's statement for a date range, built from the ledger (SPEC §6, §13).
 *
 * One section per member sub-ledger account with activity: savings, loans, fines and the merry-go-round. Amounts carry
 * the account's natural sign, so savings and loan balances read as positive numbers.
 */
final class MemberStatement
{
    /**
     * @return array{
     *     member: array{id: string, member_no: string, name: string},
     *     from: string,
     *     to: string,
     *     accounts: list<array{
     *         code: string,
     *         name: string,
     *         opening: Money,
     *         closing: Money,
     *         lines: list<array{date: string, entry_id: string, type: string, description: string, amount: Money, balance: Money}>
     *     }>
     * }
     */
    public function build(Membership $member, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $member->loadMissing('user');
        $sections = [];

        $accounts = Account::query()
            ->where('has_member_subledger', true)
            ->orderBy('code')
            ->get();

        foreach ($accounts as $account) {
            $sign = AccountCode::from($account->code)->type()->sign();
            $base = fn (): Builder => JournalLine::query()
                ->where('member_id', $member->getKey())
                ->where('account_id', $account->getKey());

            $openingNet = (int) $base()
                ->whereHas('entry', fn ($q) => $q->whereDate('effective_date', '<', $from->toDateString()))
                ->selectRaw('COALESCE(SUM(debit_minor), 0) - COALESCE(SUM(credit_minor), 0) AS net')
                ->value('net');

            $lines = $base()
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->whereDate('journal_entries.effective_date', '>=', $from->toDateString())
                ->whereDate('journal_entries.effective_date', '<=', $to->toDateString())
                ->orderBy('journal_entries.effective_date')
                ->orderBy('journal_entries.posted_at')
                ->orderBy('journal_lines.id')
                ->get([
                    'journal_lines.*',
                    'journal_entries.effective_date as entry_date',
                    'journal_entries.type as entry_type',
                    'journal_entries.description as entry_description',
                ]);

            if ($openingNet === 0 && $lines->isEmpty()) {
                continue;
            }

            $running = Money::ofMinor($openingNet * $sign);
            $opening = $running;
            $rows = [];

            foreach ($lines as $line) {
                $amount = Money::ofMinor(($line->debit_minor - $line->credit_minor) * $sign);
                $running = $running->plus($amount);

                $rows[] = [
                    'date' => CarbonImmutable::parse((string) $line->getAttribute('entry_date'))->toDateString(),
                    'entry_id' => $line->journal_entry_id,
                    'type' => (string) $line->getAttribute('entry_type'),
                    'description' => (string) $line->getAttribute('entry_description'),
                    'amount' => $amount,
                    'balance' => $running,
                ];
            }

            $sections[] = [
                'code' => $account->code,
                'name' => $account->name,
                'opening' => $opening,
                'closing' => $running,
                'lines' => $rows,
            ];
        }

        return [
            'member' => [
                'id' => $member->getKey(),
                'member_no' => $member->member_no,
                'name' => $member->user->name,
            ],
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'accounts' => $sections,
        ];
    }
}
