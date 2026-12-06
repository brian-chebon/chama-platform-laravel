<?php

namespace Database\Factories\Domain;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to the current group when one is set.
 *
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    protected $model = Membership::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'group_id' => fn () => resolve(CurrentGroup::class)->id() ?? Group::factory(),
            'user_id' => User::factory(),
            // 1000-9999: tests hard-code low numbers (0001, 0042) next to factory members, so the two never clash.
            'member_no' => (string) fake()->unique()->numberBetween(1000, 9999),
            'role' => MembershipRole::Member,
            'status' => MembershipStatus::Active,
            'joined_at' => now()->subMonths(6),
        ];
    }

    public function role(MembershipRole $role): static
    {
        return $this->state(['role' => $role]);
    }

    public function status(MembershipStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
