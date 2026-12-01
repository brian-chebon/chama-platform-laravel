<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Groups\Actions\InviteMember;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Exceptions\InvalidInvite;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\InviteMemberRequest;
use App\Http\Resources\V1\MemberResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /groups/{group}/members: everyone in the group, and the invite form for officials (SPEC §1).
 */
final class MemberController extends Controller
{
    public function index(CurrentGroup $currentGroup): Response
    {
        $me = $currentGroup->membership();

        return Inertia::render('groups/members', [
            'members' => MemberResource::collection(
                Membership::query()->with('user')->orderBy('member_no')->orderBy('id')->paginate(50),
            ),
            'canInvite' => $me->isOfficial(),
            'myMembershipId' => $me->id,
            'invitableRoles' => array_values(array_map(
                fn (MembershipRole $role): string => $role->value,
                array_filter(MembershipRole::cases(), fn (MembershipRole $role): bool => Gate::allows('invite', [Membership::class, $role])),
            )),
        ]);
    }

    public function store(InviteMemberRequest $request, InviteMember $invite, CurrentGroup $currentGroup): RedirectResponse
    {
        Gate::authorize('invite', [Membership::class, $request->role()]);

        try {
            $member = $invite->handle($currentGroup->membership(), $request->name(), $request->phone(), $request->role());
        } catch (InvalidInvite $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invited :name as member :member_no.', [
            'name' => $member->user->name,
            'member_no' => $member->member_no,
        ])]);

        return back();
    }
}
