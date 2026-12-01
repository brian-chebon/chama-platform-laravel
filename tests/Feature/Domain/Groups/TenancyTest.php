<?php

use App\Domain\Groups\Actions\CreateGroup;
use App\Domain\Groups\Actions\MemberNumbers;
use App\Domain\Groups\Enums\GroupType;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Exceptions\CrossTenantWrite;
use App\Domain\Groups\Exceptions\MissingCurrentGroup;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithGroups;

uses(InteractsWithGroups::class);

it('fills group_id from the current group on create', function (): void {
    $group = $this->actingInGroup(Group::factory()->create());

    $membership = Membership::factory()->create();

    expect($membership->group_id)->toBe($group->id);
});

it('refuses to save tenant rows with no current group and no group_id', function (): void {
    Membership::query()->create(['user_id' => User::factory()->create()->id, 'member_no' => '0001']);
})->throws(MissingCurrentGroup::class);

it('refuses to save a row for another group while one is current', function (): void {
    $other = Group::factory()->create();
    $this->actingInGroup(Group::factory()->create());

    Membership::factory()->create(['group_id' => $other->id]);
})->throws(CrossTenantWrite::class);

it('refuses to move a row to another group', function (): void {
    $this->actingInGroup(Group::factory()->create());
    $membership = Membership::factory()->create();

    $membership->update(['group_id' => Group::factory()->create()->id]);
})->throws(CrossTenantWrite::class);

it('only returns rows of the current group', function (): void {
    $a = Group::factory()->create();
    $b = Group::factory()->create();
    $current = resolve(CurrentGroup::class);

    $current->run($a, fn () => Membership::factory()->count(3)->create());
    $current->run($b, fn () => Membership::factory()->count(2)->create());

    expect($current->run($a, fn () => Membership::query()->count()))->toBe(3)
        ->and($current->run($b, fn () => Membership::query()->count()))->toBe(2)
        ->and($current->run($b, fn () => Membership::query()->whereIn('group_id', [$a->id])->count()))->toBe(0);
});

it('fails closed when tenant data is queried with no current group', function (): void {
    Membership::query()->count();
})->throws(MissingCurrentGroup::class);

it('restores the previous group after run()', function (): void {
    $a = Group::factory()->create();
    $b = Group::factory()->create();
    $current = resolve(CurrentGroup::class);
    $current->set($a);

    $inside = $current->run($b, fn (): ?string => $current->id());

    expect($inside)->toBe($b->id);

    expect($current->id())->toBe($a->id);
});

it('lists all of a person\'s memberships across groups', function (): void {
    $user = User::factory()->create();
    $current = resolve(CurrentGroup::class);

    foreach (Group::factory()->count(2)->create() as $group) {
        $current->run($group, fn () => Membership::factory()->for($user)->create());
    }

    expect($user->memberships()->count())->toBe(2);
});

it('creates a group with the default chart and the founder as chairperson', function (): void {
    $founder = User::factory()->create();

    $group = resolve(CreateGroup::class)->handle($founder, 'Umoja Women Group', GroupType::Chama);

    resolve(CurrentGroup::class)->run($group, function () use ($founder): void {
        expect(Account::query()->count())->toBe(count(AccountCode::cases()))
            ->and(Account::query()->where('code', '2000')->value('has_member_subledger'))->toBeTruthy();

        $membership = Membership::query()->sole();
        expect($membership->user_id)->toBe($founder->id)
            ->and($membership->role)->toBe(MembershipRole::Chairperson)
            ->and($membership->status)->toBe(MembershipStatus::Active)
            ->and($membership->member_no)->toBe('0001');
    });

    expect($group->slug)->toBe('umoja-women-group')
        ->and($group->timezone)->toBe('Africa/Nairobi');
});

it('gives each new group a unique slug', function (): void {
    $founder = User::factory()->create();

    resolve(CreateGroup::class)->handle($founder, 'Tumaini Chama', GroupType::Chama);
    $second = resolve(CreateGroup::class)->handle($founder, 'Tumaini Chama', GroupType::Chama);

    expect($second->slug)->toBe('tumaini-chama-2');
});

it('issues member numbers in sequence', function (): void {
    $group = $this->actingInGroup(Group::factory()->create());
    Membership::factory()->create(['member_no' => '0001']);
    Membership::factory()->create(['member_no' => '0007']);

    expect(resolve(MemberNumbers::class)->next($group))->toBe('0008');
});

describe('ResolveCurrentGroup middleware', function (): void {
    beforeEach(function (): void {
        Route::middleware(['web', 'auth', 'group'])
            ->get('/_test/groups/{group}', fn () => resolve(CurrentGroup::class)->get()->name);
    });

    it('sets the current group for an active member', function (): void {
        $group = Group::factory()->create(['name' => 'Baraka Self Help Group']);
        $user = User::factory()->create();
        resolve(CurrentGroup::class)->run($group, fn () => Membership::factory()->for($user)->create());

        $this->actingAs($user)->get("/_test/groups/{$group->id}")
            ->assertOk()
            ->assertSee('Baraka Self Help Group');
    });

    it('answers 404 to people outside the group', function (): void {
        $group = Group::factory()->create();

        $this->actingAs(User::factory()->create())->get("/_test/groups/{$group->id}")->assertNotFound();
    });

    it('answers 404 to suspended members', function (): void {
        $group = Group::factory()->create();
        $user = User::factory()->create();
        resolve(CurrentGroup::class)->run($group, fn () => Membership::factory()->for($user)
            ->status(MembershipStatus::Suspended)->create());

        $this->actingAs($user)->get("/_test/groups/{$group->id}")->assertNotFound();
    });

    it('binds tenant models in the same route inside the group', function (): void {
        Route::middleware(['web', 'auth', 'group'])
            ->get('/_test/groups/{group}/members/{member}', fn (Group $group, Membership $member) => $member->member_no);

        $group = Group::factory()->create();
        $other = Group::factory()->create();
        $user = User::factory()->create();
        $mine = resolve(CurrentGroup::class)->run($group, fn () => Membership::factory()->for($user)->create(['member_no' => '0005']));
        $theirs = resolve(CurrentGroup::class)->run($other, fn () => Membership::factory()->create());

        $this->actingAs($user)->get("/_test/groups/{$group->id}/members/{$mine->id}")->assertOk()->assertSee('0005');
        $this->actingAs($user)->get("/_test/groups/{$group->id}/members/{$theirs->id}")->assertNotFound();
    });

    it('answers 404 for a group that does not exist', function (): void {
        $this->actingAs(User::factory()->create())->get('/_test/groups/01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    });
});
