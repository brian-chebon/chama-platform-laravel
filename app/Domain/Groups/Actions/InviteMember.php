<?php

declare(strict_types=1);

namespace App\Domain\Groups\Actions;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Exceptions\InvalidInvite;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Messaging\Jobs\SendSms;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * An official adds a person to the current group by phone number (SPEC §1, §3).
 *
 * - A person is one user across all groups, found by phone. A new number creates a user with no password; they sign
 *   in to the app with a code. An existing user keeps their own name and email.
 * - The membership starts as `invited`, with the next member number, and becomes `active` when they accept.
 * - Someone who left (exited) is invited back under their old member number, because numbers are never reused.
 * - They get a text saying who added them and how to sign in.
 */
final readonly class InviteMember
{
    public function __construct(
        private CurrentGroup $currentGroup,
        private MemberNumbers $memberNumbers,
    ) {}

    /**
     * @throws InvalidInvite
     */
    public function handle(
        Membership $inviter,
        string $name,
        PhoneNumber $phone,
        ?string $email = null,
        MembershipRole $role = MembershipRole::Member,
    ): Membership {
        $group = $this->currentGroup->get();

        $membership = DB::transaction(function () use ($group, $name, $phone, $email, $role): Membership {
            $user = User::query()->where('phone', $phone->e164)->first() ?? $this->createUser($name, $phone, $email, $group->locale);

            $existing = Membership::query()->where('user_id', $user->getKey())->first();

            if ($existing !== null) {
                return match ($existing->status) {
                    MembershipStatus::Active, MembershipStatus::Invited => throw InvalidInvite::alreadyMember($existing->member_no),
                    MembershipStatus::Suspended => throw InvalidInvite::suspended($existing->member_no),
                    MembershipStatus::Exited => tap($existing)->update(['status' => MembershipStatus::Invited, 'role' => $role]),
                };
            }

            return Membership::query()->create([
                'user_id' => $user->getKey(),
                'member_no' => $this->memberNumbers->next($group),
                'role' => $role,
                'status' => MembershipStatus::Invited,
                'joined_at' => null,
            ]);
        });

        $invitee = $membership->user;

        dispatch(new SendSms($phone->e164, __('sms.invite', [
            'app' => config()->string('app.name'),
            'inviter' => $inviter->user->name,
            'group' => $group->name,
            'member_no' => $membership->member_no,
            'url' => config()->string('app.url'),
        ], $invitee->locale)));

        return $membership;
    }

    private function createUser(string $name, PhoneNumber $phone, ?string $email, string $locale): User
    {
        if ($email !== null && User::query()->where('email', $email)->exists()) {
            throw InvalidInvite::emailTaken();
        }

        return User::query()->create([
            'name' => $name,
            'phone' => $phone->e164,
            'email' => $email,
            'locale' => $locale,
        ]);
    }
}
