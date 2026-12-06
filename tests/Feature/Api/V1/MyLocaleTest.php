<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Sanctum\Sanctum;

// PUT me/locale (SPEC §16): the app's language choice saved on the account, so texts, emails and the API's own
// messages follow it.

it('saves the language the person picked in the app', function (): void {
    $user = User::factory()->create(['locale' => 'en']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/me/locale', ['locale' => 'sw'])->assertOk()->assertJsonPath('data.locale', 'sw');

    expect($user->fresh()?->locale)->toBe('sw');
    $this->getJson('/api/v1/me')->assertJsonPath('data.user.locale', 'sw');
});

it('takes only English or Kiswahili', function (): void {
    $user = User::factory()->create(['locale' => 'en']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/me/locale', ['locale' => 'fr'])->assertUnprocessable()->assertJsonValidationErrors('locale');
    $this->putJson('/api/v1/me/locale')->assertUnprocessable();

    expect($user->fresh()?->locale)->toBe('en');
});

it('leaves a shared demo login as it is, as the web does', function (): void {
    config()->set('demo.enabled', true);
    $demo = User::factory()->create(['email' => 'demo.treasurer@example.com', 'locale' => 'en']);
    Sanctum::actingAs($demo);

    $this->putJson('/api/v1/me/locale', ['locale' => 'sw'])->assertOk();

    expect($demo->fresh()?->locale)->toBe('en');
});

it('needs a signed-in person', function (): void {
    $this->putJson('/api/v1/me/locale', ['locale' => 'sw'])->assertUnauthorized();
});
