<?php

declare(strict_types=1);

namespace App\Domain\Fines\Console;

use App\Domain\Fines\Actions\ApplyLateContributionFines;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Charge the automatic fines whose deadlines have passed, in every group (SPEC §6)')]
#[Signature('fines:apply {--date= : The day of the run (Y-m-d) in each group\'s timezone; defaults to today}')]
final class ApplyFinesCommand extends Command
{
    public function handle(CurrentGroup $currentGroup, ApplyLateContributionFines $lateContributions): int
    {
        $charged = 0;

        foreach (Group::query()->cursor() as $group) {
            $today = $this->option('date') !== null
                ? CarbonImmutable::parse((string) $this->option('date'), $group->timezone)
                : CarbonImmutable::now($group->timezone);

            $charged += $currentGroup->run($group, fn (): int => $lateContributions->handle($today->startOfDay()));
        }

        $this->info("Charged {$charged} fine(s).");

        return self::SUCCESS;
    }
}
