<?php

declare(strict_types=1);

namespace App\Domain\Payments\Jobs;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Actions\ReconcilePayments;
use App\Domain\Payments\Enums\ReconciliationTrigger;
use App\Domain\Shared\QueueName;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/**
 * A reconciliation an official asked for (SPEC §10). Queued, because it may ask Safaricom about many prompts; unique
 * per group, so pressing the button twice runs it once.
 */
#[Queue(QueueName::Payments)]
#[Tries(1)]
#[UniqueFor(600)]
final class ReconcileGroupPayments implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $groupId,
        public readonly ?string $requestedBy = null,
    ) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(ReconcilePayments $reconcile, CurrentGroup $currentGroup): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group instanceof Group) {
            return;
        }

        $currentGroup->run($group, function () use ($reconcile): void {
            $by = $this->requestedBy === null ? null : Membership::query()->find($this->requestedBy);
            $reconcile->handle(ReconciliationTrigger::Manual, $by);
        });
    }
}
