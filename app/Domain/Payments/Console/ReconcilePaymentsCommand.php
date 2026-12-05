<?php

declare(strict_types=1);

namespace App\Domain\Payments\Console;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Actions\ReconcilePayments;
use App\Domain\Payments\Enums\ReconciliationTrigger;
use App\Domain\Payments\Models\ReconciliationRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Check every group\'s M-Pesa payments against its books and raise issues for officials (SPEC §10)')]
#[Signature('payments:reconcile {--group= : Only the group with this ID}')]
final class ReconcilePaymentsCommand extends Command
{
    public function handle(CurrentGroup $currentGroup, ReconcilePayments $reconcile): int
    {
        $groups = Group::query()
            ->when($this->option('group') !== null, fn ($q) => $q->whereKey((string) $this->option('group')))
            ->orderBy('id');
        $totals = ['groups' => 0, 'requeried' => 0, 'settled' => 0, 'unreachable' => 0, 'opened' => 0, 'closed' => 0];

        foreach ($groups->lazyById() as $group) {
            $run = $currentGroup->run($group, fn (): ReconciliationRun => $reconcile->handle(ReconciliationTrigger::Schedule));
            $totals['groups']++;
            $totals['requeried'] += $run->requeried;
            $totals['settled'] += $run->settled;
            $totals['unreachable'] += $run->unreachable;
            $totals['opened'] += $run->issues_opened;
            $totals['closed'] += $run->issues_closed;
        }

        $this->info(sprintf(
            'Reconciled %d group(s): %d prompt(s) asked about again, %d settled, %d unreachable; %d issue(s) opened, %d closed.',
            ...array_values($totals),
        ));

        return self::SUCCESS;
    }
}
