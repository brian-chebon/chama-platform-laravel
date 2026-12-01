<?php

declare(strict_types=1);

namespace App\Domain\Groups\Actions;

use App\Domain\Groups\Enums\GroupType;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\ChartOfAccounts;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a group with its default chart of accounts (SPEC §4) and makes the founder its chairperson.
 */
final readonly class CreateGroup
{
    public function __construct(
        private CurrentGroup $currentGroup,
        private ChartOfAccounts $chart,
        private MemberNumbers $memberNumbers,
    ) {}

    public function handle(User $founder, string $name, GroupType $type, string $locale = 'en'): Group
    {
        return DB::transaction(function () use ($founder, $name, $type, $locale): Group {
            $group = Group::query()->create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'type' => $type,
                'locale' => $locale,
                'timezone' => 'Africa/Nairobi',
            ]);

            $this->currentGroup->run($group, function (Group $group) use ($founder): void {
                $this->chart->createDefaultFor($group);

                Membership::query()->create([
                    'user_id' => $founder->getKey(),
                    'member_no' => $this->memberNumbers->next($group),
                    'role' => MembershipRole::Chairperson,
                    'status' => MembershipStatus::Active,
                    'joined_at' => now(),
                ]);
            });

            return $group;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'group';
        $slug = $base;

        for ($i = 2; Group::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
