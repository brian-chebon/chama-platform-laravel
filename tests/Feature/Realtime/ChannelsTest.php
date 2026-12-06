<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithRealtime;

// Live updates (SPEC §15): who may join which private channel, and what clients are told about the connection.

uses(InteractsWithGroups::class, InteractsWithRealtime::class);

beforeEach(function (): void {
    $this->group = $this->createGroupWithChart();
    $this->otherGroup = $this->createGroupWithChart();
    [$this->member, $this->left] = resolve(CurrentGroup::class)->run($this->group, fn (): array => [
        Membership::factory()->for(User::factory())->create(),
        Membership::factory()->for(User::factory())->create(['status' => MembershipStatus::Exited]),
    ]);
    $this->user = $this->member->user;
});

describe('with live updates on', function (): void {
    beforeEach(fn () => $this->turnOnRealtime());

    it('signs a member into their group\'s channel and their own', function (): void {
        foreach (["private-group.{$this->group->id}", "private-user.{$this->user->id}"] as $channel) {
            $auth = $this->actingAs($this->user)
                ->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel])
                ->assertOk()
                ->json('auth');

            // Pusher's signature: key, then the HMAC-SHA256 of "socket_id:channel" with the secret.
            expect($auth)->toBe('test-key:'.hash_hmac('sha256', "1234.5678:{$channel}", 'test-secret'));
        }
    });

    it('refuses another group, someone else\'s channel, a member who left, and guests', function (): void {
        $this->actingAs($this->user)
            ->post('/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-group.{$this->otherGroup->id}"])
            ->assertForbidden();
        $this->actingAs($this->user)
            ->post('/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-user.{$this->left->user_id}"])
            ->assertForbidden();
        $this->actingAs($this->left->user)
            ->post('/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-group.{$this->group->id}"])
            ->assertForbidden();

        auth()->logout();
        $this->post('/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-group.{$this->group->id}"])
            ->assertForbidden();
    });

    it('signs the app\'s joins with its token, and checks the request first', function (): void {
        Sanctum::actingAs($this->user, ['*']);

        $this->postJson(route('api.v1.broadcasting.auth'), ['socket_id' => '99.1', 'channel_name' => "private-group.{$this->group->id}"])
            ->assertOk()
            ->assertExactJson(['auth' => 'test-key:'.hash_hmac('sha256', "99.1:private-group.{$this->group->id}", 'test-secret')]);
        $this->postJson(route('api.v1.broadcasting.auth'), ['socket_id' => '99.1', 'channel_name' => "private-group.{$this->otherGroup->id}"])
            ->assertForbidden();
        $this->postJson(route('api.v1.broadcasting.auth'), ['socket_id' => 'abc', 'channel_name' => 'presence-group.x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['socket_id', 'channel_name']);
    });

    it('tells the app where to connect, with the public key and never the secret', function (): void {
        Sanctum::actingAs($this->user, ['*']);

        $response = $this->getJson(route('api.v1.realtime'))->assertOk()->assertExactJson(['data' => [
            'enabled' => true,
            'broadcaster' => 'reverb',
            'key' => 'test-key',
            'host' => 'ws.chama.test',
            'port' => 443,
            'scheme' => 'https',
            'auth_endpoint' => route('api.v1.broadcasting.auth'),
            'user_channel' => "private-user.{$this->user->id}",
        ]]);

        expect($response->getContent())->not->toContain('test-secret');
    });

    it('gives pages the settings and lets the CSP connect to the socket', function (): void {
        $response = $this->actingAs($this->user)->get(route('groups.show', $this->group->id))->assertOk();

        $response->assertInertia(fn (Assert $page): Assert => $page
            ->where('realtime', ['broadcaster' => 'reverb', 'key' => 'test-key', 'host' => 'ws.chama.test', 'port' => 443, 'scheme' => 'https']));
        expect($response->headers->get('Content-Security-Policy'))->toContain("connect-src 'self' wss://ws.chama.test:443")
            ->and($response->getContent())->not->toContain('test-secret');
    });
});

describe('with live updates off', function (): void {
    it('tells the app to poll, and has nothing to sign', function (): void {
        Sanctum::actingAs($this->user, ['*']);

        $this->getJson(route('api.v1.realtime'))->assertOk()->assertExactJson(['data' => ['enabled' => false]]);
        $this->postJson(route('api.v1.broadcasting.auth'), ['socket_id' => '1.2', 'channel_name' => "private-user.{$this->user->id}"])
            ->assertNotFound();
    });

    it('gives pages no settings and keeps the CSP closed', function (): void {
        $response = $this->actingAs($this->user)->get(route('groups.show', $this->group->id))->assertOk();

        $response->assertInertia(fn (Assert $page): Assert => $page->where('realtime', null));
        expect($response->headers->get('Content-Security-Policy'))->not->toContain('wss:');
    });
});
