<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Messaging\Sms\ArraySmsSender;
use App\Domain\Messaging\Sms\SmsSender;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;

// DELETE /api/v1/me (SPEC §24): closing an account from the app, confirmed by a code texted to the person's phone.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->app->instance(SmsSender::class, $this->sms = new ArraySmsSender);
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
    $this->member = resolve(CurrentGroup::class)->run($this->group, fn (): Membership => Membership::factory()
        ->for(User::factory()->create(['name' => 'Akinyi Otieno', 'phone' => '+254700000030', 'password' => null, 'email' => null]))
        ->create(['status' => MembershipStatus::Active]));
    $this->token = $this->member->user->createToken('Tecno Spark')->plainTextToken;
});

/**
 * Asks for a sign-in code for [phone] and reads it from the text.
 */
function textedCode(string $phone): string
{
    test()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertAccepted();
    $messages = test()->sms->messagesTo($phone);
    preg_match('/\b(\d{6})\b/', (string) end($messages), $match);

    return $match[1];
}

it('closes the account with a texted code, and ends every sign-in', function (): void {
    $code = textedCode('+254700000030');

    $this->withToken($this->token)->deleteJson('/api/v1/me', ['code' => $code])->assertNoContent();

    $user = $this->member->user->refresh();
    expect($user->name)->toBe('Former member')
        ->and($user->phone)->toBeNull()
        ->and($user->tokens()->count())->toBe(0);
    $this->app['auth']->forgetGuards();
    $this->withToken($this->token)->getJson('/api/v1/me')->assertUnauthorized();
});

it('refuses a wrong code', function (): void {
    textedCode('+254700000030');

    $this->withToken($this->token)->deleteJson('/api/v1/me', ['code' => '000000'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code' => 'That code is wrong or has expired.']);

    expect($this->member->user->refresh()->name)->toBe('Akinyi Otieno');
});

it("refuses someone else's code", function (): void {
    User::factory()->create(['phone' => '+254700000031']);
    $code = textedCode('+254700000031');

    $this->withToken($this->token)->deleteJson('/api/v1/me', ['code' => $code])->assertJsonValidationErrors('code');
});

it('says why it cannot close yet, without using up the code', function (): void {
    resolve(CurrentGroup::class)->run($this->group, fn () => $this->member->update(['role' => MembershipRole::Treasurer]));
    $code = textedCode('+254700000030');

    $this->withToken($this->token)->deleteJson('/api/v1/me', ['code' => $code])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['account' => 'You are an official of Umoja Women Group.']);

    // Handed over, the same code still works.
    resolve(CurrentGroup::class)->run($this->group, fn () => $this->member->update(['role' => MembershipRole::Member]));
    $this->withToken($this->token)->deleteJson('/api/v1/me', ['code' => $code])->assertNoContent();
});
