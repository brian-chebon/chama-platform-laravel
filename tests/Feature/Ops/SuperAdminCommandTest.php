<?php

declare(strict_types=1);

use App\Models\User;

// users:super-admin (SPEC §12, §17): the only way to set the operator's flag.

it('makes a person a super-admin, and takes it away', function (): void {
    $user = User::factory()->withTwoFactor()->create(['name' => 'Neema Mfano', 'email' => 'neema@example.com']);

    $this->artisan('users:super-admin', ['email' => ' Neema@Example.com '])
        ->expectsOutput('Neema Mfano is now a super-admin.')
        ->doesntExpectOutputToContain('two-factor')
        ->assertSuccessful();
    expect($user->fresh()->is_super_admin)->toBeTrue();

    $this->artisan('users:super-admin', ['email' => 'neema@example.com', '--revoke' => true])
        ->expectsOutput('Neema Mfano is no longer a super-admin.')
        ->assertSuccessful();
    expect($user->fresh()->is_super_admin)->toBeFalse();
});

it('warns that Horizon stays closed until the person turns on 2FA', function (): void {
    User::factory()->create(['email' => 'baraka@example.com']);

    $this->artisan('users:super-admin', ['email' => 'baraka@example.com'])
        ->expectsOutputToContain('no two-factor authentication yet')
        ->assertSuccessful();
});

it('fails for an unknown email', function (): void {
    $this->artisan('users:super-admin', ['email' => 'nobody@example.com'])
        ->expectsOutput('No one signs in with nobody@example.com.')
        ->assertFailed();
});

it('refuses the shared demo logins', function (): void {
    config()->set('demo.enabled', true);
    $demo = User::factory()->create(['email' => array_values(config('demo.logins'))[0]]);

    $this->artisan('users:super-admin', ['email' => $demo->email])->assertFailed();

    expect($demo->fresh()->is_super_admin)->toBeFalse();
});

it('can\'t be set through mass assignment', function (): void {
    $user = User::query()->create(['name' => 'Amani Mfano', 'phone' => '+254700000099', 'is_super_admin' => true]);

    expect($user->fresh()->is_super_admin)->toBeFalse();
});
