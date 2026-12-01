<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// The English/Kiswahili switch (SPEC §16).

it('saves a signed-in person\'s choice and sends the Kiswahili strings', function (): void {
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->put(route('locale.update'), ['locale' => 'sw'])
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh()?->locale)->toBe('sw');

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('locale', 'sw')
            ->where('translations.Members', 'Wanachama'));
});

it('sends no strings in English, the source language', function (): void {
    $this->actingAs(User::factory()->create(['locale' => 'en']))
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'en')->where('translations', []));
});

it('remembers a guest\'s choice for the session', function (): void {
    $this->put(route('locale.update'), ['locale' => 'sw'])->assertRedirect();

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'sw'));
});

it('keeps a demo login\'s switch in the session, not on the shared account', function (): void {
    config()->set('demo.enabled', true);
    $demo = User::factory()->create(['email' => 'demo.treasurer@example.com', 'locale' => 'en']);

    $this->actingAs($demo)->put(route('locale.update'), ['locale' => 'sw'])->assertRedirect();

    $this->actingAs($demo)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'sw'));

    expect($demo->fresh()?->locale)->toBe('en');
});

it('lets a switch this session win over the saved choice', function (): void {
    $user = User::factory()->create(['locale' => 'sw']);

    $this->actingAs($user)
        ->withSession(['locale' => 'en'])
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'en'));
});

it('refuses a language the app does not have', function (): void {
    $this->put(route('locale.update'), ['locale' => 'fr'])->assertSessionHasErrors('locale');
});

it('translates server messages too', function (): void {
    app()->setLocale('sw');

    expect(__('Recorded :amount from :name.', ['amount' => 'KES 500.00', 'name' => 'Akinyi']))
        ->toBe('Umerekodi KES 500.00 kutoka kwa Akinyi.');
});
