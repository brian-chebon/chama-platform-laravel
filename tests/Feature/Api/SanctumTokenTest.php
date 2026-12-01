<?php

declare(strict_types=1);

use App\Models\User;

// Proves the Sanctum wiring through the v1 API (SPEC §13).

it('rejects API requests without a token', function (): void {
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('authenticates API requests with a personal access token', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test-device', ['read'])->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id);
});

it('stores token abilities', function (): void {
    $token = User::factory()->create()->createToken('test-device', ['read', 'pay'])->accessToken;

    expect($token->can('pay'))->toBeTrue()
        ->and($token->can('treasurer'))->toBeFalse();
});
