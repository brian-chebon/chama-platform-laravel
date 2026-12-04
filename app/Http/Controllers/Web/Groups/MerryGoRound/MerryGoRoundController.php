<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\MerryGoRound;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\MerryGoRound\Actions\StartCycle;
use App\Domain\MerryGoRound\Enums\CycleStatus;
use App\Domain\MerryGoRound\Enums\OrderMethod;
use App\Domain\MerryGoRound\Enums\SwapStatus;
use App\Domain\MerryGoRound\Models\MgrCycle;
use App\Domain\MerryGoRound\Models\MgrSwap;
use App\Http\Resources\V1\MgrCycleResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The merry-go-round page (SPEC §8, §16): the running cycles for everyone, with each person's next steps.
 */
final class MerryGoRoundController extends MgrStepController
{
    public function index(): Response
    {
        $me = $this->currentGroup->membership();
        $cycles = MgrCycle::query()->with(['schedule', 'slots.member.user'])->where('status', CycleStatus::Active)->latest()->get();
        $slotIds = $cycles->flatMap(fn (MgrCycle $c) => $c->slots->pluck('id'));
        $pending = Approval::query()
            ->where('action', ApprovalAction::MgrPayout)
            ->where('status', ApprovalStatus::Pending)
            ->whereIn('subject_id', $slotIds)
            ->with('maker.user')
            ->get()
            ->keyBy('subject_id');

        return Inertia::render('groups/merry-go-round', [
            'cycles' => MgrCycleResource::collection($cycles)->resolve(),
            // A waiting payout per slot: who asked, so the page offers "approve" to someone else.
            'payouts' => $pending->map(fn (Approval $a): array => ['maker_id' => $a->maker_id, 'maker' => $a->maker->user->name, 'reason' => $a->reason]),
            'me' => ['id' => $me->id, 'official' => $me->isOfficial(), 'canStart' => in_array($me->role, [MembershipRole::Chairperson, MembershipRole::Treasurer], true)],
            'swapParties' => MgrSwap::query()
                ->whereIn('status', [SwapStatus::Pending, SwapStatus::Accepted])
                ->whereIn('from_slot_id', $slotIds)
                ->with(['from', 'to'])
                ->get()
                ->mapWithKeys(fn (MgrSwap $w): array => [$w->id => ['from' => $w->from->member_id, 'to' => $w->to->member_id]]),
            'potSchedules' => ContributionSchedule::query()
                ->where('account_code', AccountCode::MerryGoRoundPot->value)
                ->where('active', true)
                ->whereDoesntHave('mgrCycles', fn ($q) => $q->where('status', CycleStatus::Active))
                ->orderBy('name')
                ->get(['id', 'name']),
            'members' => Membership::query()->with('user')->where('status', MembershipStatus::Active)->orderBy('member_no')->get()
                ->map(fn (Membership $m): array => ['id' => $m->id, 'member_no' => $m->member_no, 'name' => $m->user->name])->values(),
            'today' => CarbonImmutable::now($this->currentGroup->get()->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request, StartCycle $start): RedirectResponse
    {
        $data = $request->validate([
            'schedule_id' => ['required', 'string', 'size:26'],
            'name' => ['required', 'string', 'max:80'],
            'order_method' => ['required', Rule::enum(OrderMethod::class)],
            'first_payout' => ['required', 'date_format:Y-m-d'],
            'members' => ['required', 'array', 'min:2', 'max:100'],
            'members.*' => ['string', 'size:26', 'distinct'],
        ]);

        $schedule = ContributionSchedule::query()->find((string) $data['schedule_id']) ?? throw ValidationException::withMessages(['schedule_id' => __("Choose one of this group's schedules.")]);
        // In the order ticked, which is the member list's order unless the cycle is drawn at random.
        $found = Membership::query()->whereKey($data['members'])->get()->keyBy('id');
        $members = [];

        foreach ($data['members'] as $id) {
            if ($found->has($id)) {
                $members[] = $found->get($id);
            }
        }

        if (count($members) !== count($data['members'])) {
            throw ValidationException::withMessages(['members' => __('Choose members of this group.')]);
        }

        return $this->step(
            fn (): MgrCycle => $start->handle(
                $schedule,
                $members,
                OrderMethod::from($data['order_method']),
                $data['name'],
                $this->currentGroup->membership(),
                CarbonImmutable::parse($data['first_payout'], $this->currentGroup->get()->timezone),
            ),
            __('The merry-go-round has started.'),
        );
    }
}
