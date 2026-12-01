<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Console;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\LedgerVerifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Check that every entry balances and the balances projection matches the lines')]
#[Signature('ledger:verify
        {--group=* : Only these group IDs or slugs}
        {--repair : Rebuild drifted balances from the journal lines}')]
final class VerifyLedgerCommand extends Command
{
    public function handle(CurrentGroup $currentGroup, LedgerVerifier $verifier): int
    {
        /** @var list<string> $only */
        $only = (array) $this->option('group');

        $groups = Group::query()
            ->when($only !== [], fn ($q) => $q->whereIn('id', $only)->orWhereIn('slug', $only))->oldest()
            ->get();

        $failed = false;

        foreach ($groups as $group) {
            $failed = $currentGroup->run($group, fn (): bool => $this->verify($group, $verifier)) || $failed;
        }

        $this->newLine();
        $failed ? $this->error('Ledger problems found.') : $this->info("Checked {$groups->count()} group(s): all good.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return bool true when a problem remains
     */
    private function verify(Group $group, LedgerVerifier $verifier): bool
    {
        $this->line("<comment>{$group->name}</comment> ({$group->slug})");

        $unbalanced = $verifier->unbalancedEntries();
        $trialBalance = $verifier->trialBalanceMinor();
        $drift = $verifier->drift();

        foreach ($unbalanced as $entryId) {
            $this->error("  Entry {$entryId} does not balance.");
        }

        if ($trialBalance !== 0) {
            $this->error("  Trial balance is off by {$trialBalance} cents.");
        }

        if ($drift !== []) {
            $this->warn('  '.count($drift).' balance row(s) drifted from the lines:');
            $this->table(['Account', 'Member', 'Expected', 'Actual'], array_map(fn (array $row): array => [
                $row['account_id'], $row['member_id'] ?? '-', $row['expected'], $row['actual'],
            ], $drift));

            if ($this->option('repair')) {
                $this->info('  Rebuilt '.$verifier->rebuild().' balance row(s).');
                $drift = [];
            }
        }

        if ($unbalanced === [] && $trialBalance === 0 && $drift === []) {
            $this->line('  <info>OK</info>');

            return false;
        }

        return true;
    }
}
