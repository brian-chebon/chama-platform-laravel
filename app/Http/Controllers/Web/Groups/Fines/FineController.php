<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Fines;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Shared\Money;
use App\Http\Controllers\Api\V1\Fines\FineController as ApiFineController;
use App\Http\Resources\V1\FineResource;
use App\Http\Resources\V1\FineRuleResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The fines page (SPEC §6, §16): a member's own fines; for officials everyone's outstanding fines with payments,
 * waivers and charges; and the group's rules.
 */
final class FineController extends FineStepController
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Fine::class);
        $me = $this->currentGroup->membership();
        $seeAll = Gate::allows('viewAll', Fine::class);

        $fines = Fine::query()
            ->with(ApiFineController::DETAIL)
            ->unless($seeAll, fn ($q) => $q->where('member_id', $me->getKey()))
            ->when($seeAll, fn ($q) => $q->where('status', FineStatus::Outstanding))
            ->latest('charged_on')
            ->orderByDesc('id')
            ->limit(200)
            ->get();
        $mine = Fine::query()->where('member_id', $me->getKey())->where('status', FineStatus::Outstanding)->get();

        return Inertia::render('groups/fines', [
            'fines' => FineResource::withWaivers(FineResource::collection($fines))->resolve($request),
            'rules' => FineRuleResource::collection(FineRule::query()->with('schedule')->orderBy('name')->get())->resolve($request),
            'myOutstanding' => $mine->reduce(fn (Money $sum, Fine $f): Money => $sum->plus($f->remaining()), Money::zero()),
            'members' => $seeAll
                ? Membership::query()->with('user')->whereIn('status', [MembershipStatus::Active, MembershipStatus::Suspended])->orderBy('member_no')->get()
                    ->map(fn (Membership $m): array => ['id' => $m->id, 'member_no' => $m->member_no, 'name' => $m->user->name])->values()
                : [],
            'schedules' => ContributionSchedule::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'can' => [
                'seeAll' => $seeAll,
                'charge' => Gate::allows('create', Fine::class),
                'pay' => Gate::allows('pay', new Fine),
                'manageRules' => Gate::allows('manageRules', Fine::class),
            ],
            'me' => ['id' => $me->id],
            'today' => CarbonImmutable::now($this->currentGroup->get()->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request, ChargeFine $charge): RedirectResponse
    {
        Gate::authorize('create', Fine::class);
        $data = $request->validate([
            'member_id' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $member = Membership::query()->find((string) $data['member_id']) ?? throw ValidationException::withMessages(['member_id' => __('Choose a member of this group.')]);
        $timezone = $this->currentGroup->get()->timezone;

        return $this->step(
            fn (): Fine => $charge->handle($member, Money::parse((string) $data['amount']), (string) $data['reason'], CarbonImmutable::now($timezone)->startOfDay(), $this->currentGroup->membership()),
            __('The fine is charged.'),
        );
    }
}
