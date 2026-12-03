<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Grid\ContributionGrid;
use App\Domain\Contributions\Grid\GridCell;
use App\Domain\Contributions\Grid\GridData;
use App\Domain\Contributions\Grid\GridRow;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Exceptions\InvalidPosting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\RecordCashRequest;
use App\Http\Resources\V1\ContributionResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * /groups/{group}/contributions: the members × periods grid for a schedule with each member's standing, the latest
 * payments, and the treasurer's "record cash" form (SPEC §6, §16). Ordinary members see only their own row and
 * payments, as in the API.
 */
final class ContributionController extends Controller
{
    public function index(Request $request, CurrentGroup $currentGroup, ContributionGrid $grids): Response
    {
        $group = $currentGroup->get();
        $me = $currentGroup->membership();
        $schedules = ContributionSchedule::query()->where('active', true)->orderBy('name')->get();
        $schedule = $schedules->firstWhere('id', $request->string('schedule')->toString()) ?? $schedules->first();
        $today = CarbonImmutable::now($group->timezone)->startOfDay();

        $members = Membership::query()->with('user')
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::Suspended])
            ->unless($me->isOfficial(), fn ($q) => $q->whereKey($me->getKey()))
            ->orderBy('member_no')
            ->get();

        $grid = $schedule === null ? null : $grids->build($schedule, $today, $members);

        return Inertia::render('groups/contributions', [
            'schedules' => $schedules->map(fn (ContributionSchedule $s): array => [
                'id' => $s->id, 'name' => $s->name, 'amount' => $s->amount_minor, 'frequency' => $s->frequency->value,
            ])->values(),
            'schedule' => $schedule?->id,
            // The grid's columns: due dates, oldest first, and how many earlier periods the totals include.
            'periods' => [
                'due' => $grid instanceof GridData ? array_map(fn (CarbonImmutable $due): string => $due->toDateString(), $grid->dueDates) : [],
                'earlier' => $grid->earlier ?? 0,
            ],
            'rows' => $grid instanceof GridData
                ? array_map(fn (GridRow $row): array => [
                    'member' => $this->memberRow($row->member),
                    ...$row->standing->toArray(),
                    'cells' => array_map(fn (GridCell $cell): array => $cell->toArray(), $row->cells),
                ], $grid->rows)
                : $members->map(fn (Membership $member): array => ['member' => $this->memberRow($member), 'cells' => []])->values(),
            'recent' => ContributionResource::collection(
                Contribution::query()->with(['schedule', 'member.user'])
                    ->when($schedule !== null, fn ($q) => $q->where('schedule_id', $schedule?->id))
                    ->unless($me->isOfficial(), fn ($q) => $q->where('member_id', $me->getKey()))
                    ->latest('received_on')->orderByDesc('id')->limit(20)->get(),
            )->resolve(),
            'canRecord' => Gate::allows('record', Contribution::class),
            'canManageSchedules' => Gate::allows('create', ContributionSchedule::class),
            'frequencies' => array_map(fn (Frequency $frequency): string => $frequency->value, Frequency::cases()),
            'idempotencyKey' => (string) Str::ulid(),
            'today' => $today->toDateString(),
        ]);
    }

    /**
     * @return array{id: string, member_no: string, name: string, status: string}
     */
    private function memberRow(Membership $member): array
    {
        return ['id' => $member->id, 'member_no' => $member->member_no, 'name' => $member->user->name, 'status' => $member->status->value];
    }

    public function store(RecordCashRequest $request, RecordContribution $record, CurrentGroup $currentGroup): RedirectResponse
    {
        Gate::authorize('record', Contribution::class);

        $member = Membership::query()->find($request->string('member_id')->toString())
            ?? throw ValidationException::withMessages(['member_id' => __('Choose a member of this group.')]);
        $schedule = ContributionSchedule::query()->find($request->string('schedule_id')->toString())
            ?? throw ValidationException::withMessages(['schedule_id' => __("Choose one of this group's schedules.")]);

        try {
            $amount = $request->amount();
        } catch (InvalidArgumentException) {
            // The validation should have caught it; a field error is still better than a 500.
            throw ValidationException::withMessages(['amount' => __('Enter an amount in shillings, such as 1,500 or 1500.50.')]);
        }

        try {
            $record->handle(
                $member,
                $schedule,
                $amount,
                PaymentMethod::Cash,
                CarbonImmutable::parse($request->string('received_on')->toString(), $currentGroup->get()->timezone),
                $currentGroup->membership(),
                'web:'.$request->string('idempotency_key')->toString(),
            );
        } catch (InvalidContribution|InvalidPosting $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Recorded :amount from :name.', [
            'amount' => (string) $amount,
            'name' => $member->user->name,
        ])]);

        return to_route('groups.contributions.index', ['group' => $currentGroup->get()->id, 'schedule' => $schedule->id]);
    }
}
