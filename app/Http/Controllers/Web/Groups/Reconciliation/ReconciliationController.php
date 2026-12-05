<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reconciliation;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Payments\Enums\ReconciliationIssueStatus;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Payments\Models\ReconciliationRun;
use App\Http\Presenters\ReconciliationIssuePresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The reconciliation page (SPEC §10, §16): the last check against M-Pesa, the open issues with each official's next
 * step, and what was resolved lately. Officials only.
 */
final class ReconciliationController extends ReconciliationStepController
{
    public function index(): Response
    {
        Gate::authorize('viewAny', ReconciliationIssue::class);

        $timezone = $this->currentGroup->get()->timezone;
        $open = $this->issues(ReconciliationIssue::query()->where('status', ReconciliationIssueStatus::Open)->oldest()->limit(200)->get());
        $resolved = $this->issues(ReconciliationIssue::query()->where('status', ReconciliationIssueStatus::Resolved)->latest('resolved_at')->limit(20)->get());

        $approvals = Approval::query()
            ->where('status', ApprovalStatus::Pending)
            ->whereIn('action', [ApprovalAction::ReceiptAllocation, ApprovalAction::IssueResolution])
            ->whereIn('subject_id', [...$open->modelKeys(), ...$open->pluck('subject_id')->all()])
            ->with('maker.user')
            ->get()
            ->keyBy('subject_id');
        $named = fn (string $key): array => $approvals->pluck("details.{$key}")->filter()->unique()->values()->all();

        $presenter = new ReconciliationIssuePresenter(
            $approvals,
            Membership::query()->with('user')->whereKey($named('member_id'))->get()->keyBy('id'),
            ContributionSchedule::query()->whereKey($named('schedule_id'))->get()->keyBy('id'),
            $timezone,
        );

        return Inertia::render('groups/reconciliation', [
            'issues' => $open->map($presenter->present(...))->values(),
            'resolved' => $resolved->map($presenter->present(...))->values(),
            'lastRun' => $this->lastRun($timezone),
            'members' => Membership::query()->with('user')->where('status', MembershipStatus::Active)->orderBy('member_no')->get()
                ->map(fn (Membership $m): array => ['id' => $m->id, 'member_no' => $m->member_no, 'name' => $m->user->name])->values(),
            'schedules' => ContributionSchedule::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'me' => ['id' => $this->currentGroup->membership()->id],
            'today' => CarbonImmutable::now($timezone)->toDateString(),
        ]);
    }

    /**
     * @param  Collection<int, ReconciliationIssue>  $issues
     * @return Collection<int, ReconciliationIssue>
     */
    private function issues(Collection $issues): Collection
    {
        return $issues->loadMorph('subject', [
            MpesaC2bReceipt::class => ['member.user'],
            MpesaStkRequest::class => ['member.user', 'schedule'],
            ReconciliationRun::class => [],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lastRun(string $timezone): ?array
    {
        $run = ReconciliationRun::query()->with('requester.user')->latest('started_at')->first();

        if (! $run instanceof ReconciliationRun) {
            return null;
        }

        return [
            'started_at' => $run->started_at->setTimezone($timezone)->format('Y-m-d H:i'),
            'finished' => $run->finished_at !== null,
            'trigger' => $run->trigger->value,
            'requester' => $run->requester?->user->name,
            'requeried' => $run->requeried,
            'settled' => $run->settled,
            'unreachable' => $run->unreachable,
            'opened' => $run->issues_opened,
            'closed' => $run->issues_closed,
            'ledger' => $run->suspense_ledger_minor,
            'records' => $run->suspense_records_minor,
        ];
    }
}
