<?php

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;

it('keeps the account of a group member, whose ledger lines must stay', function (): void {
    $user = User::factory()->create();
    resolve(CurrentGroup::class)->run(Group::factory()->create(), fn () => Membership::factory()->for($user)->create());

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors(['password' => 'Your account holds group records, so it can\'t be deleted yet.'])
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

it('still deletes the account of someone in no group', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors();

    expect($user->fresh())->toBeNull();
});
