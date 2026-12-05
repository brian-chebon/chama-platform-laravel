<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

// Closing an account (SPEC §24, Data Protection Act 2019): the person leaves, the group's books stay whole.

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-31 09:00', 'Africa/Nairobi'));
    $this->group = $this->actingInGroup($this->createGroupWithChart());
    $this->member = Membership::factory()
        ->for(User::factory()->create(['name' => 'Wanjiku Kamau', 'email' => 'wanjiku@example.com', 'phone' => '+254700000123']))
        ->create(['status' => MembershipStatus::Active]);
    $this->saveFor($this->member, 150_000);
});

function closeAccount(User $user): TestResponse
{
    return test()->actingAs($user)->from(route('profile.edit'))->delete(route('profile.destroy'), ['password' => 'password']);
}

it('deletes someone who never belonged to a group', function (): void {
    $stranger = User::factory()->create();

    closeAccount($stranger)->assertSessionHasNoErrors()->assertRedirect(route('home'));

    expect($stranger->fresh())->toBeNull();
});

it('takes a member out of the platform and leaves the group their record, under their number', function (): void {
    $user = $this->member->user;
    $user->createToken('Pixel 8');
    $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'payment_confirmed', 'data' => ['title' => 'Paid']]);
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    closeAccount($user)->assertSessionHasNoErrors()->assertRedirect(route('home'));
    $this->assertGuest();

    $user->refresh();
    expect($user->name)->toBe('Former member')
        ->and($user->email)->toBeNull()
        ->and($user->phone)->toBeNull()
        ->and($user->password)->toBeNull()
        ->and($user->tokens()->count())->toBe(0)
        ->and($user->notifications()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse();

    resolve(CurrentGroup::class)->run($this->group, function (): void {
        $membership = $this->member->refresh();

        expect($membership->status)->toBe(MembershipStatus::Exited)
            ->and($membership->member_no)->not->toBeEmpty()
            ->and(JournalLine::query()->where('member_id', $membership->getKey())->sum('credit_minor'))->toEqual(150_000);
    });

    // The email and phone are free for someone else.
    expect(User::factory()->create(['email' => 'wanjiku@example.com', 'phone' => '+254700000123'])->exists)->toBeTrue();
});

it('refuses while the person holds an office', function (): void {
    $treasurer = $this->createMember(MembershipRole::Treasurer);

    closeAccount($treasurer->user)
        ->assertSessionHasErrors(['account' => "You are an official of {$this->group->name}. Hand the role to another member before closing your account."])
        ->assertRedirect(route('profile.edit'));

    expect($treasurer->user->fresh()->email)->not->toBeNull();
});

it('refuses while the person owes on a loan', function (): void {
    $treasurer = $this->createMember(MembershipRole::Treasurer);
    $chair = $this->createMember(MembershipRole::Chairperson);
    $guarantor = $this->createMember();
    $this->saveFor($guarantor, 3_000_000);
    $this->saveFor($this->member, 2_000_000);
    $loan = $this->activeLoan($this->loanProduct(), $this->member, 3_000_000, [[$guarantor, 1_000_000]], $treasurer, $chair, $treasurer, '2026-01-31');
    expect($loan->status)->toBe(LoanStatus::Active);

    closeAccount($this->member->user)->assertSessionHasErrors('account');

    expect($this->member->user->fresh()->name)->toBe('Wanjiku Kamau')
        ->and(Loan::query()->count())->toBe(1);
});
