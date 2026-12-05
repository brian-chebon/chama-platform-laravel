<?php

declare(strict_types=1);

namespace App\Domain\Imports\Console;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Imports\LegacyChamaImport;
use App\Domain\Imports\LegacyImportReport;
use App\Domain\Ledger\LedgerVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * `php artisan import:legacy-chama legacy umoja --as-of=2026-01-01 --dry-run` (SPEC §19, ADR 0012).
 */
#[Description('Import members and payments from the 2022 Women-group-chama app (ADR 0012)')]
#[Signature('import:legacy-chama
    {connection : The database connection holding the old app\'s tables (config/database.php "legacy")}
    {group : The group to import into, by id or slug}
    {--as-of= : The day the old balances are brought in on (the old app kept no dates); default today}
    {--dry-run : Show what would be imported, then undo it}')]
final class ImportLegacyChamaCommand extends Command
{
    public function handle(LegacyChamaImport $import, CurrentGroup $currentGroup, LedgerVerifier $verifier): int
    {
        $group = Group::query()->whereKey($this->argument('group'))->orWhere('slug', $this->argument('group'))->first();

        if (! $group instanceof Group) {
            $this->error('No group '.$this->argument('group').'.');

            return self::FAILURE;
        }

        $asOf = CarbonImmutable::parse((string) ($this->option('as-of') ?? 'today'), $group->timezone)->startOfDay();
        $legacy = DB::connection((string) $this->argument('connection'));
        $dryRun = (bool) $this->option('dry-run');

        try {
            $report = $currentGroup->run($group, fn (): LegacyImportReport => DB::transaction(function () use ($import, $legacy, $asOf, $verifier, $dryRun): LegacyImportReport {
                $report = $import->run($legacy, $asOf);

                if ($verifier->trialBalanceMinor() !== 0) {
                    throw new RuntimeException('The ledger would not balance; nothing was imported.');
                }

                if ($dryRun) {
                    throw new DryRunFinished($report);
                }

                return $report;
            }));
        } catch (DryRunFinished $done) {
            $report = $done->report;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->print($report, $group, $asOf, $dryRun);

        return self::SUCCESS;
    }

    private function print(LegacyImportReport $report, Group $group, CarbonImmutable $asOf, bool $dryRun): void
    {
        $this->info(($dryRun ? 'Dry run: nothing was saved. ' : '')."Into {$group->name}, as of {$asOf->toDateString()}:");
        $this->table(['', 'New', 'Already there'], [
            ['Members', $report->newMembers, $report->existingMembers],
            ['Payments (opening savings)', $report->newPayments, $report->existingPayments],
        ]);
        $this->line('New savings brought in: '.$report->total->format());

        foreach ($report->skipped as $line) {
            $this->warn('Skipped '.$line);
        }

        foreach ($report->warnings as $line) {
            $this->warn($line);
        }

        if ($report->loanTypes !== []) {
            $this->line('Loan types in the old app, to set up as loan products with their rates and terms: '.implode(', ', $report->loanTypes).'.');
        }

        if ($report->mentors > 0) {
            $this->line("{$report->mentors} mentor(s) not imported: the platform has no mentors, and their phone numbers were not kept.");
        }
    }
}
