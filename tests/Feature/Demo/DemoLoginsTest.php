<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function demoTreasurer(): User
{
    return User::factory()->create(['email' => 'demo.treasurer@example.com']);
}

describe('in demo mode', function (): void {
    beforeEach(function (): void {
        config()->set('demo.enabled', true);
    });

    it('stops anyone changing a demo login', function (string $method, string $route): void {
        $this->actingAs(demoTreasurer())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->call($method, route($route), ['name' => 'Changed', 'email' => 'changed@example.com', 'password' => 'password'])
            ->assertForbidden();
    })->with([
        'profile' => ['PATCH', 'profile.update'],
        'account deletion' => ['DELETE', 'profile.destroy'],
        'password' => ['PUT', 'user-password.update'],
        'turning on 2FA' => ['POST', 'two-factor.enable'],
        'turning off 2FA' => ['DELETE', 'two-factor.disable'],
        'new recovery codes' => ['POST', 'two-factor.regenerate-recovery-codes'],
        'adding a passkey' => ['POST', 'passkey.store'],
        'signing out other browsers' => ['DELETE', 'browsers.destroy'],
    ]);

    it('refuses password resets for a demo login', function (): void {
        demoTreasurer();

        $this->post(route('password.email'), ['email' => 'Demo.Treasurer@example.com'])->assertForbidden();
    });

    it('leaves everyone else free to change their account', function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'Zawadi Mfano', 'email' => $user->email])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors()->assertRedirect();
    });

    it('shows the banner and lists the demo logins on the login page', function (): void {
        $this->get(route('login'))->assertInertia(fn (Assert $page): Assert => $page
            ->component('auth/login')
            ->where('demo', true)
            ->where('demoLogins.0', ['role' => 'treasurer', 'email' => 'demo.treasurer@example.com', 'password' => 'password'])
            ->where('demoLogins.1.email', 'demo.member@example.com'));
    });
});

describe('outside demo mode', function (): void {
    beforeEach(function (): void {
        config()->set('demo.enabled', false);
    });

    it('treats the demo addresses like any other account', function (): void {
        $this->actingAs(demoTreasurer())
            ->patch(route('profile.update'), ['name' => 'Changed', 'email' => 'demo.treasurer@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));
    });

    it('shows no banner and no demo logins', function (): void {
        $this->get(route('login'))->assertInertia(fn (Assert $page): Assert => $page
            ->where('demo', false)
            ->where('demoLogins', []));
    });
});
