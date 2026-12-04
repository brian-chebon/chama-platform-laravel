<?php

declare(strict_types=1);

namespace App\Domain\Loans\Console;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Actions\ApplyLoanPenalties;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Charge the one-time late penalty on loan installments past their grace days, in every group (SPEC §7)')]
#[Signature('loans:penalties {--date= : The day of the run (Y-m-d) in each group\'s timezone; defaults to today}')]
final class ApplyLoanPenaltiesCommand extends Command
{
    public function handle(CurrentGroup $currentGroup, ApplyLoanPenalties $penalties): int
    {
        $charged = 0;

        foreach (Group::query()->cursor() as $group) {
            $today = $this->option('date') !== null
                ? CarbonImmutable::parse((string) $this->option('date'), $group->timezone)
                : CarbonImmutable::now($group->timezone);

            $charged += $currentGroup->run($group, fn (): int => $penalties->handle($today->startOfDay()));
        }

        $this->info("Penalised {$charged} installment(s).");

        return self::SUCCESS;
    }
}
