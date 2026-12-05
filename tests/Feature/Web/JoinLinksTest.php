<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Messaging\Sms\ArraySmsSender;
use App\Domain\Messaging\Sms\SmsSender;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// Join links (app SPEC §3.11): what lets the Android app open them, the page for everyone else, and the text.

uses(InteractsWithGroups::class);

describe('assetlinks.json', function (): void {
    it('trusts no app until a signing certificate is set', function (): void {
        config(['services.android.sha256' => []]);

        $this->get('/.well-known/assetlinks.json')->assertOk()->assertExactJson([]);
    });

    it('names each package with the certificates', function (): void {
        config([
            'services.android.packages' => ['io.github.brianchebon.chama_ledger', 'io.github.brianchebon.chama_ledger.demo'],
            'services.android.sha256' => ['AB:CD'],
        ]);

        $this->get('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonCount(2)
            ->assertJsonPath('0.relation', ['delegate_permission/common.handle_all_urls'])
            ->assertJsonPath('0.target', [
                'namespace' => 'android_app',
                'package_name' => 'io.github.brianchebon.chama_ledger',
                'sha256_cert_fingerprints' => ['AB:CD'],
            ])
            ->assertJsonPath('1.target.package_name', 'io.github.brianchebon.chama_ledger.demo');
    });
});

describe('the join page', function (): void {
    it('says to get the app, and names nobody', function (): void {
        config(['services.android.store_url' => 'https://play.google.com/store/apps/details?id=x']);
        $group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
        $invite = resolve(CurrentGroup::class)->run($group, fn (): Membership => Membership::factory()->create(['status' => MembershipStatus::Invited, 'joined_at' => null]));

        $this->get("/join/{$invite->id}")
            ->assertOk()
            ->assertDontSee('Umoja Women Group')
            ->assertInertia(fn (Assert $page): Assert => $page->component('auth/join')->where('storeUrl', 'https://play.google.com/store/apps/details?id=x'));

        // Any code looks the same.
        $this->get('/join/01JE6Q4M2Z0000000000000000')->assertOk()->assertInertia(fn (Assert $page): Assert => $page->component('auth/join'));
        $this->get('/join/not-a-code')->assertNotFound();
    });

    it("opens in the invitee's language for a visitor who hasn't picked one", function (): void {
        $group = $this->createGroupWithChart();
        $invite = resolve(CurrentGroup::class)->run($group, fn (): Membership => Membership::factory()
            ->for(User::factory()->create(['locale' => 'sw']))->create(['status' => MembershipStatus::Invited, 'joined_at' => null]));

        $this->get("/join/{$invite->id}")->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'sw'));
    });
});

it("texts the invite's own join link", function (): void {
    $this->app->instance(SmsSender::class, $sms = new ArraySmsSender);
    $group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
    $treasurer = resolve(CurrentGroup::class)->run($group, fn (): Membership => Membership::factory()->role(MembershipRole::Treasurer)->create());
    Sanctum::actingAs($treasurer->user);

    $this->postJson("/api/v1/groups/{$group->id}/members", ['name' => 'Akinyi Otieno', 'phone' => '0700000030'])->assertCreated();

    $invite = Membership::query()->withoutGlobalScopes()->where('status', MembershipStatus::Invited)->sole();
    expect($sms->messagesTo('+254700000030')[0])->toContain(route('join', $invite))->toContain('To answer, open');
});
