<?php

declare(strict_types=1);

use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\LedgerService;
use App\Domain\Shared\Money;
use App\Models\Device;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;

// Signed-in phones and the personal data download (SPEC §24).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->user = User::factory()->withTwoFactor()->create(['name' => 'Baraka Mfano']);
});

it('lists the phones signed in, and signs one out', function (): void {
    $pixel = $this->user->createToken('Pixel 7')->accessToken;
    Device::query()->create(['user_id' => $this->user->id, 'personal_access_token_id' => $pixel->getKey(), 'platform' => 'android', 'fcm_token' => 'push-1']);
    $this->user->createToken('Galaxy A14');

    $this->actingAs($this->user)->get(route('devices.index'))->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/devices')
            ->has('devices', 2)
            ->where('devices.1.name', 'Pixel 7')
            ->where('devices.1.push_enabled', true));

    $this->delete(route('devices.destroy', $pixel->getKey()))->assertRedirect();

    expect(PersonalAccessToken::query()->pluck('name')->all())->toBe(['Galaxy A14'])
        ->and(Device::query()->count())->toBe(0);
});

it('cannot sign out someone else\'s phone', function (): void {
    $theirs = User::factory()->create()->createToken('Their phone')->accessToken;

    $this->actingAs($this->user)->delete(route('devices.destroy', $theirs->getKey()))->assertNotFound();
    expect(PersonalAccessToken::query()->count())->toBe(1);
});

it('downloads everything held about the person, group by group, and no secrets', function (): void {
    $group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
    resolve(CurrentGroup::class)->run($group, function (): void {
        $member = Membership::factory()->for($this->user)->create(['member_no' => '0007', 'joined_at' => '2026-01-01']);
        $chair = Membership::factory()->role(MembershipRole::Chairperson)->create();
        resolve(LedgerService::class)->post($this->cashContribution($member, 100_000));
        resolve(ChargeFine::class)->handle($member, Money::parse('200'), 'Late to the meeting', CarbonImmutable::parse('2026-04-05'), $chair);
    });
    resolve(CurrentGroup::class)->forget();
    $this->user->createToken('Pixel 7');

    $response = $this->actingAs($this->user)->get(route('data-export'))->assertOk()
        ->assertDownload('my-chama-data-2026-04-10.json');
    $content = $response->streamedContent();
    $data = json_decode($content, true, flags: JSON_THROW_ON_ERROR);

    expect($data['profile']['name'])->toBe('Baraka Mfano')
        ->and($data['profile']['two_factor_enabled'])->toBeTrue()
        ->and($data['signed_in_apps'][0]['name'])->toBe('Pixel 7')
        ->and($data['groups'][0]['group'])->toBe('Umoja Women Group')
        ->and($data['groups'][0]['member_no'])->toBe('0007')
        ->and($data['groups'][0]['fines'][0])->toMatchArray(['reason' => 'Late to the meeting', 'amount' => '200.00', 'status' => 'outstanding'])
        ->and(collect($data['groups'][0]['ledger'])->pluck('credit')->all())->toContain('1000.00')
        ->and($content)->not->toContain((string) $this->user->password)
        ->and($content)->not->toContain('two_factor_secret')
        ->and($content)->not->toContain('recovery');
});
