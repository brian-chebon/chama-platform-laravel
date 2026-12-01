<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Contributions\ContributionArrears;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\GroupResource;
use App\Http\Resources\V1\MyMembershipResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('You and your groups')]
final class GroupController extends Controller
{
    /**
     * GET /api/v1/groups: the groups the person is an active member of.
     */
    #[Endpoint('My groups', 'The groups the person is an active member of, oldest membership first.')]
    #[ResponseFromFile('docs/api/responses/groups.index.json')]
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $memberships = $user->memberships()
            ->with('group')
            ->where('status', MembershipStatus::Active)->oldest()
            ->get();

        return MyMembershipResource::collection($memberships);
    }

    /**
     * GET /api/v1/groups/{group}: the home screen summary (app SPEC §3.2). Group totals are for officials only.
     */
    #[Endpoint('Group home screen', 'The group, your membership, your balances, and where you stand on each contribution schedule. Officials also get the group\'s totals.')]
    #[ResponseFromFile('docs/api/responses/groups.show.json')]
    #[ResponseFromFile('docs/api/responses/errors.not-found.json', 404, description: 'Not an active member of this group')]
    public function show(CurrentGroup $currentGroup, LedgerService $ledger, ContributionArrears $arrears): JsonResponse
    {
        $group = $currentGroup->get();
        $me = $currentGroup->membership()->load('group');
        $today = CarbonImmutable::now($group->timezone)->startOfDay();

        $schedules = ContributionSchedule::query()->where('active', true)->orderBy('name')->get();

        $data = [
            'group' => new GroupResource($group),
            'my_membership' => new MyMembershipResource($me),
            'my_balances' => [
                'savings' => $ledger->balance(AccountCode::MemberSavings, $me),
                'loans' => $ledger->balance(AccountCode::LoansReceivable, $me),
                'fines' => $ledger->balance(AccountCode::FinesReceivable, $me),
                'merry_go_round' => $ledger->balance(AccountCode::MerryGoRoundPot, $me),
            ],
            'my_contributions' => $schedules->map(fn (ContributionSchedule $schedule): array => [
                'schedule' => ['id' => $schedule->id, 'name' => $schedule->name],
                ...$arrears->forMember($schedule, $me, $today)->toArray(),
            ])->values(),
        ];

        if ($me->isOfficial()) {
            $data['totals'] = [
                'active_members' => Membership::query()->active()->count(),
                'cash_at_hand' => $ledger->balance(AccountCode::CashWithTreasurer),
                'mpesa' => $ledger->balance(AccountCode::MpesaPaybill),
                'savings' => $ledger->balance(AccountCode::MemberSavings),
                'loans_outstanding' => $ledger->balance(AccountCode::LoansReceivable),
                'welfare_fund' => $ledger->balance(AccountCode::WelfareFund),
                'unallocated_receipts' => $ledger->balance(AccountCode::UnallocatedReceipts),
            ];
        }

        return response()->json(['data' => $data]);
    }
}
