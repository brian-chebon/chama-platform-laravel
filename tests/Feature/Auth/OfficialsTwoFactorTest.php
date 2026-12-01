<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// Officials must use 2FA on the web (SPEC §1, §12).

function officialWithout2fa(MembershipRole $role = MembershipRole::Treasurer): User
{
    $user = User::factory()->create();
    Membership::factory()->for($user)->role($role)->create();

    return $user;
}

it('sends an official without 2FA to the security page', function (MembershipRole $role): void {
    $this->actingAs(officialWithout2fa($role))
        ->get(route('dashboard'))
        ->assertRedirect(route('security.edit'));
})->with([MembershipRole::Treasurer, MembershipRole::Secretary, MembershipRole::Chairperson]);

it('explains the requirement on the security page', function (): void {
    $this->actingAs(officialWithout2fa())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->where('twoFactorRequired', true));
});

it('keeps the settings pages open, so there is no redirect loop', function (): void {
    $this->actingAs(officialWithout2fa())
        ->get(route('profile.edit'))
        ->assertOk();
});

// A member with an active group is sent on to it, so "let in" means that redirect rather than security settings.

it('lets an official with 2FA in', function (): void {
    $user = User::factory()->withTwoFactor()->create();
    $membership = Membership::factory()->for($user)->role(MembershipRole::Chairperson)->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('groups.show', $membership->group_id));

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('twoFactorRequired', false));
});

it('does not ask ordinary members for 2FA', function (): void {
    $user = User::factory()->create();
    $membership = Membership::factory()->for($user)->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('groups.show', $membership->group_id));
});

it('only counts roles in groups the person is active in', function (MembershipStatus $status): void {
    $user = User::factory()->create();
    Membership::factory()->for($user)->role(MembershipRole::Chairperson)->status($status)->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
})->with([MembershipStatus::Invited, MembershipStatus::Exited, MembershipStatus::Suspended]);

it('answers JSON requests with 403 instead of a redirect', function (): void {
    $this->actingAs(officialWithout2fa())
        ->getJson(route('dashboard'))
        ->assertForbidden();
});

it('exempts the demo treasurer, whose 2FA is locked off', function (): void {
    config()->set('demo.enabled', true);
    $user = User::factory()->create(['email' => 'demo.treasurer@example.com']);
    $membership = Membership::factory()->for($user)->role(MembershipRole::Treasurer)->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('groups.show', $membership->group_id));
});

it('does not exempt the same address outside demo mode', function (): void {
    config()->set('demo.enabled', false);
    $user = User::factory()->create(['email' => 'demo.treasurer@example.com']);
    Membership::factory()->for($user)->role(MembershipRole::Treasurer)->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('security.edit'));
});
