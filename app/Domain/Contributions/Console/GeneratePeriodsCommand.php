<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Console;

use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Create contribution periods that have come due, for every active schedule in every group')]
#[Signature('contributions:generate-periods {--until= : Date (Y-m-d) to generate up to; defaults to today}')]
final class GeneratePeriodsCommand extends Command
{
    public function handle(CurrentGroup $currentGroup, GeneratePeriods $generate): int
    {
        $created = 0;

        foreach (Group::query()->cursor() as $group) {
            $until = $this->option('until') !== null
                ? CarbonImmutable::parse((string) $this->option('until'), $group->timezone)
                : CarbonImmutable::now($group->timezone);

            $created += $currentGroup->run($group, function () use ($generate, $until): int {
                $count = 0;

                foreach (ContributionSchedule::query()->where('active', true)->get() as $schedule) {
                    $count += $generate->handle($schedule, $until);
                }

                return $count;
            });
        }

        $this->info("Created {$created} period(s).");

        return self::SUCCESS;
    }
}
