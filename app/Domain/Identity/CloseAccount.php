<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\Exceptions\AccountCannotClose;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Closes a person's account (SPEC §24, Kenya Data Protection Act 2019: anonymisation on exit).
 *
 * Someone who never belonged to a group is deleted outright. Someone who did leaves records the group must keep
 * (contributions, loans, fines, minutes: the ledger is append-only), so instead the person is taken out of them: the
 * account keeps its id but loses the name, email, phone, password, two-factor secrets, passkeys, phones signed in and
 * messages, and each membership becomes an exited member's. The group still sees "Former member" and the member number
 * against the old records. Not while the person still owes on a loan (the group needs to reach them), nor while they
 * hold an office (a group must not lose its chair or treasurer by surprise).
 */
final readonly class CloseAccount
{
    public function __construct(private CurrentGroup $currentGroup) {}

    public function handle(User $user): void
    {
        $this->ensureCanClose($user);

        if (! Membership::query()->withoutGlobalScopes()->where('user_id', $user->getKey())->exists()) {
            $user->delete();

            return;
        }

        $this->anonymise($user);
    }

    /**
     * @throws AccountCannotClose when the person still holds an office or owes on a loan
     */
    public function ensureCanClose(User $user): void
    {
        $memberships = Membership::query()->withoutGlobalScopes()->with('group')->where('user_id', $user->getKey())->get();

        foreach ($memberships as $membership) {
            if ($membership->status === MembershipStatus::Active && $membership->role->isOfficial()) {
                throw AccountCannotClose::stillOfficial($membership->group->name);
            }

            $owes = $this->currentGroup->run($membership->group, fn (): bool => Loan::query()
                ->where('member_id', $membership->getKey())
                ->whereIn('status', [LoanStatus::Active, LoanStatus::Defaulted])
                ->exists());

            if ($owes) {
                throw AccountCannotClose::loanOutstanding($membership->group->name);
            }
        }
    }

    private function anonymise(User $user): void
    {
        DB::transaction(function () use ($user): void {
            Membership::query()->withoutGlobalScopes()->where('user_id', $user->getKey())
                ->update(['status' => MembershipStatus::Exited, 'role' => MembershipRole::Member]);

            $user->tokens()->delete();
            $user->notifications()->delete();

            foreach (['passkeys', 'sessions'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('user_id', $user->getKey())->delete();
                }
            }

            $user->forceFill([
                'name' => __('Former member'),
                'email' => null,
                'pending_email' => null,
                'phone' => null,
                'phone_verified_at' => null,
                'email_verified_at' => null,
                'password' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'remember_token' => null,
                'notification_preferences' => null,
                'is_super_admin' => false,
            ])->save();
        });
    }
}
