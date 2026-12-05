<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

// "Sign out other browsers" (SPEC §24): the password's hash is renewed, and AuthenticateSession ends the other sessions.

it('ends the other browsers\' sessions and keeps this one', function (): void {
    $user = User::factory()->create();
    // Another browser, signed in earlier: its session holds the hash of the password as it was then.
    $before = Auth::guard('web')->hashPasswordForCookie($user->password);

    $this->actingAs($user)
        ->from(route('devices.index'))
        ->delete(route('browsers.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('devices.index'));

    $user->refresh();
    expect(Hash::check('password', $user->password))->toBeTrue();

    // This browser carries on.
    $this->get(route('devices.index'))->assertOk();

    // The other one is signed out at its next request.
    $this->app['auth']->forgetGuards();
    $this->actingAs($user)->withSession(['password_hash_web' => $before])->get(route('devices.index'))->assertRedirect(route('login'));
});

it('needs the password', function (): void {
    $user = User::factory()->create();
    $hash = $user->password;

    $this->actingAs($user)
        ->from(route('devices.index'))
        ->delete(route('browsers.destroy'), ['password' => 'wrong'])
        ->assertSessionHasErrors('password');

    expect($user->refresh()->password)->toBe($hash);
});
