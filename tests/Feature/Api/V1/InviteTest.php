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
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// Officials add members by phone; the invited person accepts or declines (SPEC §1, §3, §12).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->app->instance(SmsSender::class, $this->sms = new ArraySmsSender);
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);

    [$this->chair, $this->treasurer, $this->member] = resolve(CurrentGroup::class)->run($this->group, fn (): array => [
        Membership::factory()->role(MembershipRole::Chairperson)
            ->for(User::factory()->create(['name' => 'Chair Person']))->create(['member_no' => '0001']),
        Membership::factory()->role(MembershipRole::Treasurer)
            ->for(User::factory()->create(['name' => 'Treasurer Test']))->create(['member_no' => '0002']),
        Membership::factory()
            ->for(User::factory()->create(['name' => 'Member Test']))->create(['member_no' => '0003']),
    ]);

    resolve(CurrentGroup::class)->forget();

    $this->invite = fn (array $data) => $this->postJson("/api/v1/groups/{$this->group->id}/members", $data);
    $this->fresh = fn () => $this->app['auth']->forgetGuards();
});

describe('inviting', function (): void {
    it('adds a new person by phone with the next member number and texts them', function (): void {
        Sanctum::actingAs($this->treasurer->user);

        ($this->invite)(['name' => 'Akinyi Test', 'phone' => '0700 000 030'])
            ->assertCreated()
            ->assertJsonPath('data.member_no', '0004')
            ->assertJsonPath('data.name', 'Akinyi Test')
            ->assertJsonPath('data.status', 'invited')
            ->assertJsonPath('data.role', 'member')
            ->assertJsonPath('data.joined_at', null)
            ->assertJsonPath('data.phone', '+254700000030');

        $user = User::query()->where('phone', '+254700000030')->sole();

        expect($user->email)->toBeNull()
            ->and($user->password)->toBeNull()
            ->and($user->locale)->toBe($this->group->locale)
            ->and($this->sms->messagesTo('+254700000030'))->toHaveCount(1)
            ->and($this->sms->messagesTo('+254700000030')[0])
            ->toContain('Treasurer Test')
            ->toContain('Umoja Women Group')
            ->toContain('0004');
    });

    it('keeps the name and email of someone who already has an account', function (): void {
        User::factory()->create(['name' => 'Their Own Name', 'email' => 'own@example.com', 'phone' => '+254700000031']);
        Sanctum::actingAs($this->chair->user);

        ($this->invite)(['name' => 'What The Official Typed', 'phone' => '+254700000031'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Their Own Name');

        expect(User::query()->where('phone', '+254700000031')->sole()->email)->toBe('own@example.com');
    });

    it('never lets an official set someone\'s email, which would let them reset the password', function (): void {
        Sanctum::actingAs($this->chair->user);

        ($this->invite)(['name' => 'Akinyi Test', 'phone' => '+254700000030', 'email' => 'official@example.com'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['email']]);

        expect(User::query()->where('phone', '+254700000030')->exists())->toBeFalse()
            ->and(User::query()->where('email', 'official@example.com')->exists())->toBeFalse();
    });

    it('does not let ordinary members invite', function (): void {
        Sanctum::actingAs($this->member->user);

        ($this->invite)(['name' => 'Akinyi Test', 'phone' => '+254700000030'])
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');

        expect($this->sms->sent)->toBeEmpty();
    });

    it('lets only the chairperson invite straight into an official role', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        ($this->invite)(['name' => 'Akinyi Test', 'phone' => '+254700000030', 'role' => 'secretary'])->assertForbidden();

        ($this->fresh)();
        Sanctum::actingAs($this->chair->user);
        ($this->invite)(['name' => 'Akinyi Test', 'phone' => '+254700000030', 'role' => 'secretary'])
            ->assertCreated()
            ->assertJsonPath('data.role', 'secretary');
    });

    it('refuses someone already in the group', function (): void {
        $this->member->user->update(['phone' => '+254700000033']);
        Sanctum::actingAs($this->chair->user);

        ($this->invite)(['name' => 'Again', 'phone' => '+254700000033'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'domain_rule')
            ->assertJsonPath('detail', 'This person is already in the group as member 0003.');
    });

    it('invites someone who left back under their old number', function (): void {
        $this->member->user->update(['phone' => '+254700000033']);
        $this->member->update(['status' => MembershipStatus::Exited]);
        Sanctum::actingAs($this->chair->user);

        ($this->invite)(['name' => 'Member Test', 'phone' => '+254700000033'])
            ->assertCreated()
            ->assertJsonPath('data.id', $this->member->id)
            ->assertJsonPath('data.member_no', '0003')
            ->assertJsonPath('data.status', 'invited');
    });

    it('refuses to invite a suspended member back', function (): void {
        $this->member->user->update(['phone' => '+254700000033']);
        $this->member->update(['status' => MembershipStatus::Suspended]);
        Sanctum::actingAs($this->chair->user);

        ($this->invite)(['name' => 'Member Test', 'phone' => '+254700000033'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'domain_rule');
    });

    it('validates the invite', function (): void {
        Sanctum::actingAs($this->chair->user);

        ($this->invite)(['phone' => 'not a phone', 'role' => 'king'])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['name', 'phone', 'role']]);
    });

    it('limits invites per official', function (): void {
        RateLimiter::for('invites', fn (): Limit => Limit::perHour(1)->by('test'));
        Sanctum::actingAs($this->chair->user);

        ($this->invite)(['name' => 'One', 'phone' => '+254700000030'])->assertCreated();
        ($this->invite)(['name' => 'Two', 'phone' => '+254700000031'])->assertTooManyRequests();
    });

    it('refuses an unknown status filter', function (): void {
        Sanctum::actingAs($this->chair->user);

        $this->getJson("/api/v1/groups/{$this->group->id}/members?status=pending")
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['status']]);
    });

    it('lists pending invites with a status filter', function (): void {
        Sanctum::actingAs($this->chair->user);
        ($this->invite)(['name' => 'Akinyi Test', 'phone' => '+254700000030'])->assertCreated();

        $this->getJson("/api/v1/groups/{$this->group->id}/members?status=invited")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Akinyi Test');
    });
});

describe('answering an invite', function (): void {
    beforeEach(function (): void {
        Sanctum::actingAs($this->chair->user);
        $this->inviteId = ($this->invite)(['name' => 'Akinyi Test', 'phone' => '+254700000030'])->json('data.id');
        $this->invitee = User::query()->where('phone', '+254700000030')->sole();
        ($this->fresh)();
    });

    it('shows the invite in GET me, and the group stays closed until accepted', function (): void {
        Sanctum::actingAs($this->invitee);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.memberships.0.id', $this->inviteId)
            ->assertJsonPath('data.memberships.0.status', 'invited')
            ->assertJsonPath('data.memberships.0.group.name', 'Umoja Women Group');

        $this->getJson("/api/v1/groups/{$this->group->id}")->assertNotFound();
    });

    it('joins the group on accept', function (): void {
        Sanctum::actingAs($this->invitee);

        $this->postJson("/api/v1/invites/{$this->inviteId}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.joined_at', '2026-04-10')
            ->assertJsonPath('data.group.name', 'Umoja Women Group');

        $this->getJson("/api/v1/groups/{$this->group->id}")->assertOk();
    });

    it('keeps the membership as exited on decline, so the number is not reused', function (): void {
        Sanctum::actingAs($this->invitee);

        $this->postJson("/api/v1/invites/{$this->inviteId}/decline")->assertNoContent();
        $this->postJson("/api/v1/invites/{$this->inviteId}/accept")->assertNotFound();

        ($this->fresh)();
        Sanctum::actingAs($this->chair->user);
        ($this->invite)(['name' => 'Next Person', 'phone' => '+254700000031'])->assertJsonPath('data.member_no', '0005');
    });

    it('answers 404 for someone else\'s invite', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->postJson("/api/v1/invites/{$this->inviteId}/accept")
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found');
    });

    it('works end to end: invite, sign in by code, accept', function (): void {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0700000030'])->assertAccepted();
        $messages = $this->sms->messagesTo('+254700000030');
        preg_match('/\b(\d{6})\b/', end($messages), $match);

        $token = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '0700000030', 'code' => $match[1], 'device_name' => 'Tecno Spark',
        ])->assertOk()->json('data.token');

        ($this->fresh)();
        $this->withToken($token)->postJson("/api/v1/invites/{$this->inviteId}/accept")->assertOk();
        ($this->fresh)();
        $this->withToken($token)->getJson("/api/v1/groups/{$this->group->id}")
            ->assertOk()
            ->assertJsonPath('data.my_membership.member_no', '0004');
    });
});
