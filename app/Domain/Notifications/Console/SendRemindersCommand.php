<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Console;

use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\ContributionArrears;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Notifications\Messages\ContributionReminder;
use App\Domain\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Remind members of contributions due in two days (SPEC §11)')]
#[Signature('notifications:reminders {--date= : The day of the run (Y-m-d) in each group\'s timezone; defaults to today}')]
final class SendRemindersCommand extends Command
{
    /** How many days ahead a reminder goes out. */
    public const int DAYS_AHEAD = 2;

    public function handle(CurrentGroup $currentGroup, ContributionArrears $arrears, Notifier $notifier): int
    {
        $sent = 0;

        foreach (Group::query()->cursor() as $group) {
            $today = $this->option('date') !== null
                ? CarbonImmutable::parse((string) $this->option('date'), $group->timezone)->startOfDay()
                : CarbonImmutable::now($group->timezone)->startOfDay();
            $due = $today->addDays(self::DAYS_AHEAD);

            $sent += $currentGroup->run($group, function () use ($group, $today, $due, $arrears, $notifier): int {
                $sent = 0;

                foreach (ContributionSchedule::query()->with('overrides')->where('active', true)->get() as $schedule) {
                    if (GeneratePeriods::nextDueDate($schedule, $due)?->toDateString() !== $due->toDateString()) {
                        continue;
                    }

                    $members = Membership::query()->with('user')->active()->whereDate('joined_at', '<=', $due->toDateString())->get();

                    foreach ($members as $member) {
                        $behind = $arrears->forMember($schedule, $member, $today)->arrears();
                        $notifier->send($member->user, new ContributionReminder(
                            $group->id,
                            $group->name,
                            $schedule->name,
                            $schedule->amountFor($member)->format(),
                            $due->toDateString(),
                            $behind->isPositive() ? $behind->format() : null,
                        ));
                        $sent++;
                    }
                }

                return $sent;
            });
        }

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
