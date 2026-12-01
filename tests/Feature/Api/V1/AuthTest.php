<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Identity\Actions\IssueDeviceToken;
use App\Domain\Identity\Enums\DevicePlatform;
use App\Domain\Identity\Jobs\IssueOtp;
use App\Domain\Messaging\Sms\ArraySmsSender;
use App\Domain\Messaging\Sms\SmsSender;
use App\Models\Device;
use App\Models\OtpCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

// Phone sign-in, device tokens and the device list (SPEC §11, §12, §13).

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00:00'));
    $this->app->instance(SmsSender::class, $this->sms = new ArraySmsSender);
    $this->user = User::factory()->create(['name' => 'Wanjiku Test', 'phone' => '+254700000010']);

    $this->sendCode = fn (string $phone = '+254700000010') => $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone]);

    $this->verify = fn (string $code, string $phone = '+254700000010') => $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => $phone,
        'code' => $code,
        'device_name' => 'Pixel 8',
        'platform' => 'android',
    ]);

    $this->lastCode = function (): string {
        $messages = $this->sms->messagesTo('+254700000010');
        expect($messages)->not->toBeEmpty();
        expect(preg_match('/\b(\d{6})\b/', end($messages), $match))->toBe(1);

        return $match[1];
    };

    $this->tokenFor = fn (User $user, string $device = 'Pixel 8'): string => resolve(IssueDeviceToken::class)
        ->handle($user, $device, DevicePlatform::Android)->plainTextToken;

    // A new request in the same test must authenticate again, not reuse the user from the last one.
    $this->fresh = fn () => $this->app['auth']->forgetGuards();
});

describe('requesting a code', function (): void {
    it('texts a six-digit code to a known number written the local way', function (): void {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0700 000 010'])
            ->assertAccepted()
            ->assertJsonPath('data.expires_in', 300);

        expect($this->sms->sent)->toHaveCount(1)
            ->and($this->sms->sent[0]['to'])->toBe('+254700000010')
            ->and($this->sms->sent[0]['message'])->toStartWith('Your '.config('app.name').' code is ')
            ->and(($this->lastCode)())->toMatch('/^\d{6}$/');
    });

    it('texts in the person\'s language', function (): void {
        $this->user->update(['locale' => 'sw']);

        ($this->sendCode)()->assertAccepted();

        expect($this->sms->sent[0]['message'])->toStartWith('Msimbo wako wa '.config('app.name').' ni ');
    });

    it('answers an unknown number the same way and texts nobody', function (): void {
        $known = ($this->sendCode)()->assertAccepted()->json();
        $unknown = ($this->sendCode)('+254700000099')->assertAccepted()->json();

        expect($unknown)->toBe($known)
            ->and($this->sms->sent)->toHaveCount(1);
    });

    it('refuses something that is not a phone number', function (): void {
        ($this->sendCode)('not a phone')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['phone']]);
    });

    it('sends at most three codes per number in ten minutes', function (): void {
        foreach (range(1, 3) as $ignored) {
            ($this->sendCode)()->assertAccepted();
        }

        ($this->sendCode)()
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'rate_limited')
            ->assertHeader('Retry-After');

        $this->travel(601)->seconds();

        ($this->sendCode)()->assertAccepted();
        expect($this->sms->sent)->toHaveCount(4);
    });

    it('limits unknown numbers the same way, so the limit gives nothing away', function (): void {
        foreach (range(1, 3) as $ignored) {
            ($this->sendCode)('+254700000099')->assertAccepted();
        }

        ($this->sendCode)('+254700000099')->assertTooManyRequests();
    });

    it('limits sign-in requests per IP', function (): void {
        RateLimiter::for('otp', fn (): Limit => Limit::perMinute(2)->by('test'));

        ($this->sendCode)('+254700000020')->assertAccepted();
        ($this->sendCode)('+254700000021')->assertAccepted();
        ($this->sendCode)('+254700000022')->assertTooManyRequests()->assertJsonPath('code', 'rate_limited');
    });

    it('queues the same encrypted job for known and unknown numbers', function (): void {
        Queue::fake();

        ($this->sendCode)()->assertAccepted();
        ($this->sendCode)('+254700000099')->assertAccepted();

        Queue::assertPushed(IssueOtp::class, 2);
        Queue::assertPushed(IssueOtp::class, fn (IssueOtp $job): bool => $job->phone === '+254700000099');
        expect(new IssueOtp('+254700000010'))->toBeInstanceOf(ShouldBeEncrypted::class)
            ->and(OtpCode::query()->count())->toBe(0);
    });

    it('stores only a hash of the code', function (): void {
        ($this->sendCode)()->assertAccepted();

        $stored = OtpCode::query()->sole();

        expect($stored->code_hash)->toMatch('/^[0-9a-f]{64}$/')
            ->not->toBe(($this->lastCode)())
            ->and($stored->expires_at->toDateTimeString())->toBe('2026-04-10 09:05:00');
    });
});

describe('verifying a code', function (): void {
    it('signs in and returns a 30-day device token', function (): void {
        ($this->sendCode)();

        $response = ($this->verify)(($this->lastCode)())
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $this->user->id)
            ->assertJsonPath('data.expires_at', '2026-05-10T09:00:00+00:00');

        ($this->fresh)();
        $this->withToken($response->json('data.token'))->getJson('/api/v1/me')->assertOk();

        expect($this->user->fresh()?->phone_verified_at)->not->toBeNull()
            ->and(Device::query()->sole()->platform)->toBe(DevicePlatform::Android);
    });

    it('gives the token the abilities of the person\'s active roles', function (): void {
        Membership::factory()->for($this->user)->role(MembershipRole::Treasurer)->create();
        Membership::factory()->for($this->user)->create();
        Membership::factory()->for($this->user)->role(MembershipRole::Chairperson)->status(MembershipStatus::Exited)->create();

        ($this->sendCode)();

        ($this->verify)(($this->lastCode)())
            ->assertOk()
            ->assertJsonPath('data.abilities', ['pay', 'read', 'treasurer']);
    });

    it('gives someone with no active group read access only', function (): void {
        ($this->sendCode)();

        ($this->verify)(($this->lastCode)())->assertJsonPath('data.abilities', ['read']);
    });

    it('refuses a wrong code', function (): void {
        ($this->sendCode)();
        $wrong = ($this->lastCode)() === '000000' ? '111111' : '000000';

        ($this->verify)($wrong)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['code']]);
    });

    it('burns a code after five wrong tries', function (): void {
        ($this->sendCode)();
        $code = ($this->lastCode)();
        $wrong = $code === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $ignored) {
            ($this->verify)($wrong)->assertUnprocessable();
        }

        ($this->verify)($code)->assertUnprocessable();
    });

    it('caps wrong tries per number at twenty a day, across codes', function (): void {
        foreach (range(1, 4) as $ignored) {
            ($this->sendCode)()->assertAccepted();
            $wrong = ($this->lastCode)() === '000000' ? '111111' : '000000';

            foreach (range(1, 5) as $alsoIgnored) {
                ($this->verify)($wrong)->assertUnprocessable();
            }

            $this->travel(601)->seconds();
        }

        ($this->sendCode)()->assertAccepted();
        ($this->verify)(($this->lastCode)())->assertUnprocessable();

        $this->travel(1)->days();

        ($this->sendCode)()->assertAccepted();
        ($this->verify)(($this->lastCode)())->assertOk();
    });

    it('does not count tries when the phone has no live code, so junk requests cannot lock a member out', function (): void {
        RateLimiter::for('otp', fn (): Limit => Limit::none());

        foreach (range(1, 25) as $ignored) {
            ($this->verify)('123456')->assertUnprocessable();
        }

        ($this->sendCode)()->assertAccepted();
        ($this->verify)(($this->lastCode)())->assertOk();
    });

    it('expires codes after five minutes', function (): void {
        ($this->sendCode)();
        $this->travel(301)->seconds();

        ($this->verify)(($this->lastCode)())->assertUnprocessable();
    });

    it('accepts each code once', function (): void {
        ($this->sendCode)();
        $code = ($this->lastCode)();

        ($this->verify)($code)->assertOk();
        ($this->verify)($code)->assertUnprocessable();
    });

    it('replaces the old code when a new one is sent', function (): void {
        ($this->sendCode)();
        $first = ($this->lastCode)();
        ($this->sendCode)();
        $second = ($this->lastCode)();

        if ($first !== $second) {
            ($this->verify)($first)->assertUnprocessable();
        }

        ($this->verify)($second)->assertOk();
    });

    it('answers an unknown number like a wrong code', function (): void {
        ($this->verify)('123456', '+254700000099')
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'That code is wrong or has expired. Ask for a new one.');
    });
});

describe('tokens and devices', function (): void {
    it('expires tokens after 30 days', function (): void {
        $token = ($this->tokenFor)($this->user);

        $this->travel(30)->days();
        $this->travel(1)->minutes();

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    });

    it('signs out only the device that asks', function (): void {
        $phone = ($this->tokenFor)($this->user, 'Pixel 8');
        $tablet = ($this->tokenFor)($this->user, 'Galaxy Tab');

        $this->withToken($phone)->postJson('/api/v1/auth/logout')->assertNoContent();

        ($this->fresh)();
        $this->withToken($phone)->getJson('/api/v1/me')->assertUnauthorized();
        ($this->fresh)();
        $this->withToken($tablet)->getJson('/api/v1/me')->assertOk();

        expect(Device::query()->count())->toBe(1);
    });

    it('lists the person\'s own devices and marks the current one', function (): void {
        $phone = ($this->tokenFor)($this->user, 'Pixel 8');
        ($this->tokenFor)($this->user, 'Galaxy Tab');
        ($this->tokenFor)(User::factory()->create(), 'Someone else\'s phone');

        $this->withToken($phone)->getJson('/api/v1/devices')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Galaxy Tab')
            ->assertJsonPath('data.0.current', false)
            ->assertJsonPath('data.1.name', 'Pixel 8')
            ->assertJsonPath('data.1.current', true)
            ->assertJsonPath('data.1.platform', 'android')
            ->assertJsonPath('data.1.push_enabled', false)
            ->assertJsonMissingPath('data.1.fcm_token');
    });

    it('revokes another of the person\'s devices', function (): void {
        $phone = ($this->tokenFor)($this->user, 'Pixel 8');
        $tablet = ($this->tokenFor)($this->user, 'Galaxy Tab');
        $tabletId = (int) explode('|', $tablet)[0];

        $this->withToken($phone)->deleteJson("/api/v1/devices/{$tabletId}")->assertNoContent();

        ($this->fresh)();
        $this->withToken($tablet)->getJson('/api/v1/me')->assertUnauthorized();
    });

    it('answers 404 for someone else\'s device', function (): void {
        $phone = ($this->tokenFor)($this->user);
        $theirs = ($this->tokenFor)(User::factory()->create());
        $theirsId = (int) explode('|', $theirs)[0];

        $this->withToken($phone)->deleteJson("/api/v1/devices/{$theirsId}")
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found');

        ($this->fresh)();
        $this->withToken($theirs)->getJson('/api/v1/me')->assertOk();
    });

    it('registers the current device for push', function (): void {
        $phone = ($this->tokenFor)($this->user);

        $this->withToken($phone)->postJson('/api/v1/devices', ['fcm_token' => 'fcm-test-token-1', 'platform' => 'android'])
            ->assertOk()
            ->assertJsonPath('data.push_enabled', true)
            ->assertJsonPath('data.current', true);

        expect(Device::query()->sole()->fcm_token)->toBe('fcm-test-token-1');
    });

    it('moves a push token to the newest sign-in on the same phone', function (): void {
        $old = ($this->tokenFor)($this->user, 'Pixel 8');
        $new = ($this->tokenFor)($this->user, 'Pixel 8');

        $this->withToken($old)->postJson('/api/v1/devices', ['fcm_token' => 'fcm-test-token-1', 'platform' => 'android'])->assertOk();
        ($this->fresh)();
        $this->withToken($new)->postJson('/api/v1/devices', ['fcm_token' => 'fcm-test-token-1', 'platform' => 'android'])->assertOk();

        expect(Device::query()->whereNotNull('fcm_token')->count())->toBe(1)
            ->and(Device::query()->where('fcm_token', 'fcm-test-token-1')->sole()->token->name)->toBe('Pixel 8')
            ->and(Device::query()->where('fcm_token', 'fcm-test-token-1')->sole()->personal_access_token_id)
            ->toBe((int) explode('|', $new)[0]);
    });
});
