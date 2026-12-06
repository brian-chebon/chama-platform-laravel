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
use App\Domain\Documents\Actions\UploadDocument;
use App\Domain\Documents\Enums\DocumentKind;
use App\Domain\Documents\Jobs\ExtractDocumentText;
use App\Domain\Fines\Actions\CreateFineRule;
use App\Domain\Fines\Actions\PayFine;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Actions\CreateGroup;
use App\Domain\Groups\Actions\MemberNumbers;
use App\Domain\Groups\Enums\GroupType;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Loans\Actions\ApplyForLoan;
use App\Domain\Loans\Actions\ApplyLoanPenalties;
use App\Domain\Loans\Actions\DecideLoanApproval;
use App\Domain\Loans\Actions\DisburseLoan;
use App\Domain\Loans\Actions\RecordLoanRepayment;
use App\Domain\Loans\Actions\RequestLoanApproval;
use App\Domain\Loans\Actions\RespondToGuarantee;
use App\Domain\Loans\Actions\SaveLoanProduct;
use App\Domain\Loans\Actions\SubmitLoan;
use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Loans\LoanEligibility;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Meetings\Actions\CloseMeeting;
use App\Domain\Meetings\Actions\MarkAttendance;
use App\Domain\Meetings\Actions\PublishMinutes;
use App\Domain\Meetings\Actions\ReviewMinutes;
use App\Domain\Meetings\Actions\SaveMinutes;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Actions\ReconcilePayments;
use App\Domain\Payments\Actions\RecordC2bReceipt;
use App\Domain\Payments\Enums\ReconciliationTrigger;
use App\Domain\Payments\Gateway\C2bPayment;
use App\Domain\Shared\Money;
use App\Features\Ai;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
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
    /** The sandbox's last meeting, as the secretary typed it: decisions, tasks and amounts for the AI summary to find. */
    private const string DRAFT_NOTES = "The chairperson opened the meeting at 2 pm.\n"
        ."Agreed to raise the merry-go-round contribution to KES 1,200 from next month.\n"
        ."The treasurer will bank the cash collected today by Friday.\n"
        ."Resolved that members who pay after the 20th pay a KES 100 late fee.\n"
        ."The secretary will send every member the new contribution dates.\n"
        .'The meeting closed at 4 pm.';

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
        private readonly SaveLoanProduct $saveLoanProduct,
        private readonly LoanEligibility $loanEligibility,
        private readonly ApplyForLoan $applyForLoan,
        private readonly RespondToGuarantee $respondToGuarantee,
        private readonly SubmitLoan $submitLoan,
        private readonly RequestLoanApproval $requestLoanApproval,
        private readonly DecideLoanApproval $decideLoanApproval,
        private readonly DisburseLoan $disburseLoan,
        private readonly RecordLoanRepayment $recordLoanRepayment,
        private readonly ApplyLoanPenalties $applyLoanPenalties,
        private readonly RecordC2bReceipt $recordC2bReceipt,
        private readonly ReconcilePayments $reconcilePayments,
        private readonly CreateFineRule $createFineRule,
        private readonly ScheduleMeeting $scheduleMeeting,
        private readonly MarkAttendance $markAttendance,
        private readonly CloseMeeting $closeMeeting,
        private readonly SaveMinutes $saveMinutes,
        private readonly ReviewMinutes $reviewMinutes,
        private readonly PublishMinutes $publishMinutes,
        private readonly PayFine $payFine,
        private readonly UploadDocument $uploadDocument,
    ) {}

    public function run(): void
    {
        $this->random = new Randomizer(new Mt19937(self::SEED));
        $this->now = CarbonImmutable::now(self::TIMEZONE);
        $this->today = $this->now->startOfDay();
        $this->start = $this->today->subMonthsNoOverflow((int) config('demo.history_months', 24))->startOfMonth();
        $this->unknownPasswordHash = Hash::make(Str::random(64));

        // Years of fictional history would otherwise text, push and mail everyone in it.
        Notifier::muted(fn () => $this->seed());
    }

    private function seed(): void
    {
        $previousTestNow = CarbonImmutable::getTestNow();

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

        $sandbox = $this->seedGroup(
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
            lastMinutesInDraft: true,
        );

        $this->seedReconciliation($sandbox);
        $this->seedDocuments($sandbox);

        // Visitors can try the AI summary on last month's draft minutes; the demo runs the fake driver (ADR 0014).
        Feature::for($sandbox)->activate(Ai::class);

        // Each sandbox member's note on last month, as the 1st would have made it (SPEC §20c). Only with the fake
        // driver: a seeder must never send a real batch.
        if (config('ai.driver') === 'fake') {
            Artisan::call('ai:monthly-notes', ['--month' => $this->today->subMonthNoOverflow()->format('Y-m')]);
            Artisan::call('ai:collect-batches');
        }
    }

    /**
     * The sandbox's documents (SPEC §9), all fictional: the constitution as adopted and as amended a year later, and
     * the fines by-law made when the absence fine started. Their text is read at once, so the demo's AI has it.
     */
    private function seedDocuments(Group $group): void
    {
        $this->currentGroup->run($group, function (): void {
            $secretary = Membership::query()->where('role', MembershipRole::Secretary)->sole();
            $files = [
                [24, DocumentKind::Constitution, 'Constitution', 'constitution-v1.md'],
                [12, DocumentKind::Constitution, 'Constitution', 'constitution-v2.md'],
                [4, DocumentKind::Bylaws, 'Fines', 'fines.md'],
            ];

            foreach ($files as [$monthsAgo, $kind, $title, $file]) {
                $this->travelTo($this->today->subMonthsNoOverflow($monthsAgo)->setTime(11, 0));
                $path = database_path("seeders/demo/{$file}");
                $document = $this->uploadDocument->handle($secretary, $kind, $title, new UploadedFile($path, $file, 'text/markdown', test: true));
                dispatch_sync(new ExtractDocumentText($document->id, $document->group_id));
            }
        });
    }

    /**
     * The last three monthly meetings, held and minuted, and next month's (SPEC §9). Most members come; a few are late,
     * send an apology or stay away, and the absence rule fines those who stayed away. With $lastMinutesInDraft, last
     * month's minutes are the secretary's notes, not yet reviewed.
     *
     * @param  list<array{membership: Membership, habit: string, leaves: CarbonImmutable|null, status: MembershipStatus}>  $members
     */
    private function seedMeetings(array $members, bool $lastMinutesInDraft = false): void
    {
        $byRole = collect($members)->map(fn (array $m): Membership => $m['membership'])->keyBy(fn (Membership $m): string => $m->role->value);
        $chair = $byRole->get(MembershipRole::Chairperson->value);

        if (! $chair instanceof Membership) {
            return;
        }

        $secretary = $byRole->get(MembershipRole::Secretary->value) ?? $chair;
        $treasurer = $byRole->get(MembershipRole::Treasurer->value);
        $this->travelTo($this->today->subMonthsNoOverflow(4)->setTime(9, 0));
        $this->createFineRule->handle('Missed meeting', FineRuleType::Absence, Money::ofMinor(20_000), startsOn: $this->today->subMonthsNoOverflow(4));
        $agenda = "1. Contributions and arrears\n2. Loans\n3. Merry-go-round\n4. Any other business";

        foreach ([3, 2, 1] as $monthsAgo) {
            $at = $this->today->subMonthsNoOverflow($monthsAgo)->startOfMonth()->addDays(5)->setTime(14, 0);
            $this->travelTo($at->subDays(10));
            $meeting = $this->scheduleMeeting->handle($secretary, $at->format('F Y').' meeting', $at, 'Community hall', $agenda);
            $this->travelTo($at->addHours(3));

            foreach (Membership::query()->active()->whereDate('joined_at', '<=', $at->toDateString())->get() as $member) {
                $roll = $this->random->getInt(1, 100);
                $status = match (true) {
                    $roll <= 78 => AttendanceStatus::Present,
                    $roll <= 86 => AttendanceStatus::Late,
                    $roll <= 93 => AttendanceStatus::Apology,
                    default => null,
                };

                if ($status !== null) {
                    $this->markAttendance->handle($meeting, $member, $status, $secretary);
                }
            }

            $closed = $this->closeMeeting->handle($meeting, $secretary);

            // The older meetings' fines are paid to the treasurer a week later; last month's are still owed.
            if ($monthsAgo > 1 && $treasurer instanceof Membership && $closed['fines'] > 0) {
                $this->travelTo($at->addWeek());

                foreach (Fine::query()->where('meeting_id', $meeting->getKey())->get() as $fine) {
                    $this->payFine->handle($fine, $fine->remaining(), PaymentMethod::Cash, $at->addWeek(), $treasurer);
                }
            }
            if ($monthsAgo === 1 && $lastMinutesInDraft) {
                $this->saveMinutes->handle($meeting, $secretary, self::DRAFT_NOTES);

                continue;
            }

            $this->saveMinutes->handle($meeting, $secretary, "The chairperson opened the meeting at 2 pm.\nThe treasurer read the month's contributions and loan repayments.\nMembers in arrears were reminded to pay before the next meeting.", ['Members in arrears pay by the 20th.']);
            $this->reviewMinutes->handle($meeting, $chair);
            $this->publishMinutes->handle($meeting, $chair);
        }

        $next = $this->today->addMonthNoOverflow()->startOfMonth()->addDays(5)->setTime(14, 0);
        $this->travelTo($this->now);
        $this->scheduleMeeting->handle($secretary, $next->format('F Y').' meeting', $next, 'Community hall', $agenda);
    }

    /**
     * Two M-Pesa payments nobody could match, so the reconciliation page has work for the officials (SPEC §10): a till
     * payment, which carries no account number, and a paybill payment with a name typed for the account number. Then
     * the night's check, so the page shows when it last ran.
     */
    private function seedReconciliation(Group $group): void
    {
        $this->currentGroup->run($group, function (): void {
            $payments = [
                ['Buy Goods', 50_000, null, '2547 ***** 318', 'WANJIKU', 3],
                ['Pay Bill', 100_000, 'BARAKA', '2547 ***** 204', 'BARAKA', 1],
            ];

            foreach ($payments as [$type, $minor, $account, $phone, $name, $daysAgo]) {
                $paidAt = $this->now->subDays($daysAgo)->setTime(19, 12);
                $this->travelTo($paidAt);
                $this->recordC2bReceipt->handle(new C2bPayment(
                    // Fictional receipts in M-Pesa's shape: ten capitals and digits, unique across the demo.
                    transId: 'TL'.$this->random->getBytesFromString('ABCDEFGHJKLMNPQRSTUVWXYZ23456789', 8),
                    transactionType: $type,
                    amount: Money::ofMinor($minor),
                    paidAt: $paidAt,
                    shortcode: '600000',
                    billRef: $account,
                    msisdnMasked: $phone,
                    firstName: $name,
                ));
            }

            $this->travelTo($this->today->setTime(2, 0));
            $this->reconcilePayments->handle(ReconciliationTrigger::Schedule);
        });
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
        bool $lastMinutesInDraft = false,
    ): Group {
        $this->travelTo($this->start->setTime(10, 0));
        $group = $this->createGroup->handle($people[0], $name, $type, $locale);

        $this->currentGroup->run($group, function (Group $group) use ($people, $schedules, $habits, $exits, $lastMinutesInDraft): void {
            DB::transaction(function () use ($group, $people, $schedules, $habits, $exits, $lastMinutesInDraft): void {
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

                $this->seedLoans($members);
                $this->applyExits($members);
                $this->seedMeetings($members, $lastMinutesInDraft);
            });
        });

        return $group;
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
     * Loans in every state a visitor should see (SPEC §7): one repaid, one being repaid with a late installment, one
     * waiting for the second official, and a draft waiting for a guarantor. Amounts follow each borrower's real limit,
     * so the rules pass the way they would for a real group.
     *
     * @param  list<array{membership: Membership, habit: string, leaves: CarbonImmutable|null, status: MembershipStatus}>  $members
     */
    private function seedLoans(array $members): void
    {
        $byRole = collect($members)->map(fn (array $m): Membership => $m['membership'])->keyBy(fn (Membership $m): string => $m->role->value);
        $chair = $byRole->get(MembershipRole::Chairperson->value);
        $treasurer = $byRole->get(MembershipRole::Treasurer->value);
        $stayers = collect($members)
            ->filter(fn (array $m): bool => $m['leaves'] === null && $m['membership']->role === MembershipRole::Member)
            ->map(fn (array $m): Membership => $m['membership'])
            ->sortBy(fn (Membership $m): string => $m->joined_at?->toDateString() ?? '')
            ->values();

        if (! $chair instanceof Membership || ! $treasurer instanceof Membership || $stayers->count() < 6) {
            return;
        }

        $this->travelTo($this->start->addMonthsNoOverflow(1)->setTime(11, 0));
        $development = $this->saveLoanProduct->handle([
            'name' => 'Development', 'interest_method' => InterestMethod::Reducing, 'rate_bp' => 100, 'term_months' => 6,
            'savings_multiple_bp' => 30_000, 'fee_bp' => 100, 'penalty_bp' => 1_000, 'grace_days' => 7, 'guarantors_required' => 2,
            'min_membership_months' => 6,
        ]);
        $emergency = $this->saveLoanProduct->handle([
            'name' => 'Emergency', 'interest_method' => InterestMethod::Flat, 'rate_bp' => 200, 'term_months' => 3,
            'savings_multiple_bp' => 10_000, 'fee_minor' => Money::ofMinor(10_000), 'penalty_bp' => 500, 'grace_days' => 3,
            'min_membership_months' => 3,
        ]);

        [$a, $b, $c, $d, $e, $f] = $stayers->take(6)->all();
        $officials = [$treasurer, $chair];

        $this->lend($emergency, $a, [], $this->today->subMonthsNoOverflow(6), $officials, paidInstallments: 3);
        // Paid the first installment only, so the second is late and penalised.
        $this->lend($development, $b, [$c, $d], $this->today->subMonthsNoOverflow(3), $officials, paidInstallments: 1);
        $this->lend($development, $e, [$c, $f], $this->today->subDays(2), $officials, stopAt: 'recommended');
        $this->lend($emergency, $a, [$f], $this->today, $officials, stopAt: 'draft');

        // Late installments get their penalty, as the nightly job would have done.
        $this->travelTo($this->now);
        $this->applyLoanPenalties->handle($this->today);
    }

    /**
     * One loan through its life up to $stopAt, starting on $on: half the borrower's room under the product's limit,
     * guarantors pledging what their free savings allow, and repayments made on their due dates.
     *
     * @param  list<Membership>  $guarantors
     * @param  array{Membership, Membership}  $officials  the maker and the checker
     */
    private function lend(
        LoanProduct $product,
        Membership $borrower,
        array $guarantors,
        CarbonImmutable $on,
        array $officials,
        int $paidInstallments = 0,
        string $stopAt = 'disbursed',
    ): void {
        $this->travelTo($on->setTime(10, 0));
        $room = $product->limitFor($this->loanEligibility->freeSavings($borrower))->minus($this->loanEligibility->owedOnOpenLoans($borrower));
        $principal = Money::ofMinor(intdiv($room->minor, 2 * 100_000) * 100_000); // half the room, in whole thousands

        if ($principal->lessThan(Money::ofMinor(200_000))) {
            return;
        }

        $pledges = [];

        foreach ($guarantors as $guarantor) {
            $free = $this->loanEligibility->freeSavings($guarantor);
            $pledge = Money::ofMinor(intdiv(min($free->minor, intdiv($principal->minor, 2)), 10_000) * 10_000);

            if ($pledge->isPositive()) {
                $pledges[] = ['member' => $guarantor, 'amount' => $pledge];
            }
        }

        // A short history (the tests seed two months) leaves some borrowers too new or too poor: skip those loans.
        if (! $this->loanEligibility->quote($product, $borrower, $principal, $on)->eligible() || count($pledges) < $product->guarantors_required) {
            return;
        }

        $loan = $this->applyForLoan->handle($product, $borrower, $principal, $pledges, $this->pick(['Stock for the shop', 'School fees', 'A dairy cow', 'Seeds and fertiliser', 'Repairs to the house']), $borrower);

        if ($stopAt === 'draft') {
            return;
        }

        foreach ($pledges as $pledge) {
            $this->respondToGuarantee->handle($loan, $pledge['member'], true);
        }

        $this->submitLoan->handle($loan);
        [$maker, $checker] = $officials;
        $approval = $this->requestLoanApproval->handle($loan, $maker, 'Saves every month; the purpose is checked.');

        if ($stopAt === 'recommended') {
            return;
        }

        $this->decideLoanApproval->handle($approval, $checker, true, 'Agreed at the meeting.');
        $this->disburseLoan->handle($loan, $maker, PaymentMethod::Mpesa, $on);

        foreach ($loan->installments()->limit($paidInstallments)->get() as $installment) {
            $due = CarbonImmutable::parse($installment->due_on->toDateString(), self::TIMEZONE);

            if ($due->gt($this->today)) {
                break;
            }

            $this->travelTo($due->setTime(17, 30));
            $this->recordLoanRepayment->handle($loan, $installment->refresh()->owed(), PaymentMethod::Mpesa, $due, $maker);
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
