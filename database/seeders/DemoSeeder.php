<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Demo\DemoMode;
use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Actions\VoidContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\ContributionPeriod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Actions\CreateGroup;
use App\Domain\Groups\Actions\MemberNumbers;
use App\Domain\Groups\Enums\GroupType;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The public demo's data (SPEC §25): three fictional groups with two years of contributions, and the sandbox group
 * that holds the two demo logins.
 *
 * - Every person is made up: names are drawn from common first names and surnames, emails are at example.com (a
 *   domain reserved for examples), and nobody has a phone number.
 * - Everything goes through the domain actions, so the ledger, arrears and statements are the real thing.
 * - The clock is set to each payment's date while it is recorded, so timestamps read like two years of use.
 * - A fixed random seed makes every reset produce the same people and the same payment pattern.
 */
final class DemoSeeder extends Seeder
{
    private const int SEED = 2026;

    private const string TIMEZONE = 'Africa/Nairobi';

    private const array WOMEN = [
        'Achieng', 'Akinyi', 'Amina', 'Atieno', 'Beatrice', 'Chebet', 'Esther', 'Faith', 'Grace', 'Halima', 'Janet',
        'Jepkosgei', 'Joyce', 'Kerubo', 'Lucy', 'Mercy', 'Moraa', 'Mumbua', 'Nafula', 'Naliaka', 'Neema', 'Njeri',
        'Nyokabi', 'Purity', 'Rose', 'Wairimu', 'Wambui', 'Wanjiru', 'Zawadi',
    ];

    private const array MEN = [
        'Baraka', 'Barasa', 'Daniel', 'David', 'Hassan', 'Joseph', 'Juma', 'Kibet', 'Kiprono', 'Mutua', 'Mwangi',
        'Njoroge', 'Ochieng', 'Omondi', 'Otieno', 'Peter', 'Samuel', 'Wafula',
    ];

    private const array SURNAMES = [
        'Achola', 'Barasa', 'Chege', 'Kamau', 'Kariuki', 'Kimani', 'Kiprotich', 'Langat', 'Maina', 'Mutiso', 'Mutua',
        'Mwangi', 'Ndungu', 'Njoroge', 'Nyaga', 'Ochieng', 'Odhiambo', 'Omondi', 'Onyango', 'Otieno', 'Owino',
        'Rotich', 'Wafula', 'Wekesa',
    ];

    /**
     * How each kind of member pays, in percent and days: the chance of paying a period on time, how many days early
     * (negative) or late that is, the chance of paying only half, and the chance of catching up a missed period a
     * few weeks later.
     */
    private const array HABITS = [
        'reliable' => ['pays' => 97, 'days' => [-4, 2], 'half' => 0, 'catchUp' => 95],
        'irregular' => ['pays' => 85, 'days' => [-2, 14], 'half' => 5, 'catchUp' => 60],
        'struggling' => ['pays' => 65, 'days' => [0, 28], 'half' => 30, 'catchUp' => 20],
    ];

    private Randomizer $random;

    private CarbonImmutable $now;

    private CarbonImmutable $today;

    private CarbonImmutable $start;

    private string $unknownPasswordHash;

    /** @var array<string, true> */
    private array $usedNames = [];

    public function __construct(
        private readonly CreateGroup $createGroup,
        private readonly MemberNumbers $memberNumbers,
        private readonly CreateSchedule $createSchedule,
        private readonly GeneratePeriods $generatePeriods,
        private readonly RecordContribution $recordContribution,
        private readonly VoidContribution $voidContribution,
        private readonly CurrentGroup $currentGroup,
        private readonly DemoMode $demo,
    ) {}

    public function run(): void
    {
        $this->random = new Randomizer(new Mt19937(self::SEED));
        $previousTestNow = CarbonImmutable::getTestNow();
        $this->now = CarbonImmutable::now(self::TIMEZONE);
        $this->today = $this->now->startOfDay();
        $this->start = $this->today->subMonthsNoOverflow((int) config('demo.history_months', 24))->startOfMonth();
        $this->unknownPasswordHash = Hash::make(Str::random(64));

        try {
            $umoja = $this->people(15, women: true);

            $this->seedGroup('Umoja Women Group', GroupType::Chama, 'sw', $umoja, [
                ['Monthly savings', 1_000, 5, AccountCode::MemberSavings],
                ['Merry-go-round', 500, 5, AccountCode::MerryGoRoundPot],
            ]);

            // A few Umoja members also belong to the welfare group, so the group switcher has something to show.
            $this->seedGroup('Bidii Welfare', GroupType::Welfare, 'en', [...$this->people(15), ...array_slice($umoja, 4, 3)], [
                ['Welfare contribution', 300, 10, AccountCode::WelfareFund],
            ]);

            $this->seedGroup('Tumaini SACCO', GroupType::Sacco, 'en', $this->people(24), [
                ['Monthly shares', 2_000, 28, AccountCode::MemberSavings],
            ]);

            $this->seedSandbox();
        } finally {
            Date::setTestNow($previousTestNow);
        }
    }

    /**
     * The group the public demo logins belong to (SPEC §25). Visitors may record contributions here; the nightly
     * reset puts it back.
     */
    private function seedSandbox(): void
    {
        $logins = $this->demo->loginEmails();
        $passwordHash = Hash::make($this->demo->password());

        $treasurer = $this->user('Neema Mfano', $logins['treasurer'], $passwordHash);
        $member = $this->user('Baraka Mfano', $logins['member'], $passwordHash);
        [$chair, $secretary] = $this->people(2);

        $this->seedGroup(
            'Sandbox Chama',
            GroupType::Chama,
            'en',
            [$chair, $treasurer, $secretary, $member, ...$this->people(8)],
            [
                ['Monthly savings', 500, 1, AccountCode::MemberSavings],
                ['Merry-go-round', 1_000, 15, AccountCode::MerryGoRoundPot],
            ],
            habits: [$member->id => 'irregular', $treasurer->id => 'reliable'],
            exits: false,
        );
    }

    /**
     * @param  list<User>  $people  the first is the chairperson, then the treasurer and the secretary
     * @param  list<array{string, int, int, AccountCode}>  $schedules  name, amount in shillings, due day, account
     * @param  array<int, string>  $habits  fixed payment habits by user ID
     */
    private function seedGroup(
        string $name,
        GroupType $type,
        string $locale,
        array $people,
        array $schedules,
        array $habits = [],
        bool $exits = true,
    ): void {
        $this->travelTo($this->start->setTime(10, 0));
        $group = $this->createGroup->handle($people[0], $name, $type, $locale);

        $this->currentGroup->run($group, function (Group $group) use ($people, $schedules, $habits, $exits): void {
            DB::transaction(function () use ($group, $people, $schedules, $habits, $exits): void {
                $members = $this->addMembers($group, $people, $habits, $exits);
                $treasurer = collect($members)->first(fn (array $m): bool => $m['membership']->role === MembershipRole::Treasurer);

                foreach ($schedules as [$scheduleName, $shillings, $dueDay, $account]) {
                    $this->travelTo($this->start->setTime(10, 30));
                    $schedule = $this->createSchedule->handle(
                        $scheduleName, Money::ofMinor($shillings * 100), Frequency::Monthly, $dueDay, $this->start, $account,
                    );
                    $this->generatePeriods->handle($schedule, $this->today);

                    $this->recordHistory($schedule, $members, $treasurer['membership'] ?? null);
                }

                $this->applyExits($members);
            });
        });
    }

    /**
     * @param  list<User>  $people
     * @param  array<int, string>  $habits
     * @return list<array{membership: Membership, habit: string, leaves: CarbonImmutable|null, status: MembershipStatus}>
     */
    private function addMembers(Group $group, array $people, array $habits, bool $exits): array
    {
        $founder = Membership::query()->where('user_id', $people[0]->id)->firstOrFail();
        $founder->forceFill(['joined_at' => $this->start])->save();

        $members = [];

        foreach ($people as $i => $person) {
            $membership = $i === 0 ? $founder : $this->join($group, $person, match ($i) {
                1 => MembershipRole::Treasurer,
                2 => MembershipRole::Secretary,
                default => MembershipRole::Member,
            }, $i < 6 || $this->chance(80) ? $this->start : $this->laterJoinDate());

            // In the main groups one ordinary member left part-way through, and another is suspended for not paying.
            [$habit, $leaves, $status] = match (true) {
                $exits && $i === 4 => [
                    $this->habit(),
                    $this->start->addMonths($this->random->getInt(6, 14))->addDays($this->random->getInt(0, 20)),
                    MembershipStatus::Exited,
                ],
                $exits && $i === 5 => [
                    'struggling',
                    $this->today->subDays($this->random->getInt(20, 50)),
                    MembershipStatus::Suspended,
                ],
                default => [$habits[$person->id] ?? $this->habit(), null, MembershipStatus::Active],
            };

            $members[] = ['membership' => $membership, 'habit' => $habit, 'leaves' => $leaves, 'status' => $status];
        }

        return $members;
    }

    private function join(Group $group, User $person, MembershipRole $role, CarbonImmutable $joinedOn): Membership
    {
        $this->travelTo($joinedOn->setTime(11, 0));

        return Membership::query()->create([
            'user_id' => $person->id,
            'member_no' => $this->memberNumbers->next($group),
            'role' => $role,
            'status' => MembershipStatus::Active,
            'joined_at' => $joinedOn,
        ]);
    }

    /**
     * Plans every payment for the schedule from each member's habit, then records them in date order. Two payments
     * per schedule are entered twice and the copy voided the next day, as happens in real books.
     *
     * @param  list<array{membership: Membership, habit: string, leaves: CarbonImmutable|null, status: MembershipStatus}>  $members
     */
    private function recordHistory(ContributionSchedule $schedule, array $members, ?Membership $treasurer): void
    {
        $dueDates = ContributionPeriod::query()
            ->where('schedule_id', $schedule->id)
            ->oldest('due_on')
            ->pluck('due_on')
            ->map(fn (mixed $date): CarbonImmutable => CarbonImmutable::parse((string) $date, self::TIMEZONE)->startOfDay());

        $payments = [];

        foreach ($dueDates as $due) {
            foreach ($members as $member) {
                $joined = CarbonImmutable::parse($member['membership']->joined_at?->toDateString() ?? $this->start, self::TIMEZONE);
                $habit = self::HABITS[$member['habit']];

                if ($joined->gt($due) || ($member['leaves'] !== null && $member['leaves']->lte($due))) {
                    continue;
                }

                $paidOn = match (true) {
                    $this->chance($habit['pays']) => $due->addDays($this->random->getInt(...$habit['days']))->max($joined),
                    $this->chance($habit['catchUp']) => $due->addDays($this->random->getInt(20, 50)),
                    default => null,
                };

                if (! $paidOn instanceof CarbonImmutable) {
                    continue;
                }

                if ($paidOn->gt($this->today) || ($member['leaves'] !== null && $paidOn->gte($member['leaves']))) {
                    continue;
                }

                $amount = $this->chance($habit['half']) ? $schedule->amount_minor->splitEvenly(2)[0] : $schedule->amount_minor;
                $payments[] = [$paidOn, $member['membership'], $amount];
            }
        }

        usort($payments, fn (array $a, array $b): int => [$a[0], $a[1]->member_no] <=> [$b[0], $b[1]->member_no]);

        $duplicates = $payments === [] ? [] : $this->random->pickArrayKeys($payments, min(2, count($payments)));

        foreach ($payments as $i => [$paidOn, $membership, $amount]) {
            $method = $this->chance(65) ? PaymentMethod::Mpesa : PaymentMethod::Cash;
            $this->travelTo($paidOn->setTime($this->random->getInt(8, 19), $this->random->getInt(0, 59)));
            $this->recordContribution->handle($membership, $schedule, $amount, $method, $paidOn, $treasurer);

            if (in_array($i, $duplicates, true) && $paidOn->lt($this->today)) {
                $copy = $this->recordContribution->handle($membership, $schedule, $amount, $method, $paidOn, $treasurer);
                $this->travelTo($paidOn->addDay()->setTime(9, 15));
                $this->voidContribution->handle($copy, 'Recorded twice by mistake.', $treasurer);
            }
        }
    }

    /**
     * Status changes come last: contributions can only be recorded for active members.
     *
     * @param  list<array{membership: Membership, habit: string, leaves: CarbonImmutable|null, status: MembershipStatus}>  $members
     */
    private function applyExits(array $members): void
    {
        foreach ($members as $member) {
            if ($member['leaves'] !== null) {
                $this->travelTo($member['leaves']->setTime(12, 0));
                $member['membership']->forceFill(['status' => $member['status']])->save();
            }
        }
    }

    /**
     * @return list<User>
     */
    private function people(int $count, bool $women = false): array
    {
        $people = [];

        for ($i = 0; $i < $count; $i++) {
            do {
                $first = $this->pick($women ? self::WOMEN : [...self::WOMEN, ...self::MEN]);
                $last = $this->pick(self::SURNAMES);
                $name = "{$first} {$last}";
            } while ($first === $last || isset($this->usedNames[$name]));

            $people[] = $this->user($name, Str::slug($name, '.').'@example.com', $this->unknownPasswordHash);
        }

        return $people;
    }

    private function user(string $name, string $email, string $passwordHash): User
    {
        $this->usedNames[$name] = true;
        $this->travelTo($this->start->setTime(9, 0));

        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'phone' => null,
            'locale' => $this->chance(25) ? 'sw' : 'en',
            'password' => $passwordHash,
            'email_verified_at' => $this->start,
        ])->save();

        return $user;
    }

    private function habit(): string
    {
        $roll = $this->random->getInt(1, 100);

        return match (true) {
            $roll <= 65 => 'reliable',
            $roll <= 90 => 'irregular',
            default => 'struggling',
        };
    }

    private function laterJoinDate(): CarbonImmutable
    {
        $months = (int) $this->start->diffInMonths($this->today);

        return $this->start->addMonths($this->random->getInt(min(2, $months), max(2, $months - 4)))->addDays($this->random->getInt(0, 20));
    }

    private function chance(int $percent): bool
    {
        return $this->random->getInt(1, 100) <= $percent;
    }

    /**
     * @param  list<string>  $values
     */
    private function pick(array $values): string
    {
        return $values[$this->random->getInt(0, count($values) - 1)];
    }

    private function travelTo(CarbonImmutable $moment): void
    {
        Date::setTestNow($moment->min($this->now));
    }
}
