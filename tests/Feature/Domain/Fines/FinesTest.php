<?php

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Contributions\Models\ContributionScheduleOverride;
use App\Domain\Fines\Actions\ApplyLateContributionFines;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Actions\CreateFineRule;
use App\Domain\Fines\Actions\UpdateFineRule;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    // KES 1,000 due on the 5th: periods on 5 Jan, 5 Feb, 5 Mar and 5 Apr 2026.
    $this->monthly = resolve(CreateSchedule::class)->handle(
        'Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'),
    );
    resolve(GeneratePeriods::class)->handle($this->monthly, CarbonImmutable::now());
});

function fineMember(string $joined = '2025-12-01'): Membership
{
    return Membership::factory()->create(['joined_at' => $joined]);
}

/**
 * @param  array<string, string>  $payments  received_on => amount
 */
function pays(Membership $member, ContributionSchedule $schedule, array $payments): void
{
    foreach ($payments as $on => $amount) {
        resolve(RecordContribution::class)->handle(
            $member, $schedule, Money::parse($amount), PaymentMethod::Cash, CarbonImmutable::parse($on),
        );
    }
}

function lateRule(ContributionSchedule $schedule, ?string $amount = '100', ?int $rateBp = null, int $grace = 2, string $startsOn = '2026-03-01'): FineRule
{
    return resolve(CreateFineRule::class)->handle(
        'Late contribution', FineRuleType::LateContribution, $amount === null ? null : Money::parse($amount), $rateBp,
        $schedule, $grace, CarbonImmutable::parse($startsOn),
    );
}

function applyFines(string $today = '2026-04-10'): int
{
    return resolve(ApplyLateContributionFines::class)->handle(CarbonImmutable::parse($today));
}

/**
 * @return array<string, string> "due date" => "charged on", for one member's fines
 */
function finesOf(Membership $member): array
{
    return Fine::query()->with('period')->where('member_id', $member->getKey())->oldest('charged_on')->get()
        ->mapWithKeys(fn (Fine $fine): array => [$fine->period?->due_on->toDateString() ?? 'none' => $fine->charged_on->toDateString()])
        ->all();
}

describe('rules', function (): void {
    it('takes either a fixed amount or a rate, never both or neither', function (?string $amount, ?int $rate): void {
        lateRule($this->monthly, $amount, $rate);
    })->with([
        'both' => ['100', 500],
        'neither' => [null, null],
    ])->throws(InvalidFine::class, 'either a fixed amount or a percentage');

    it('allows a rate only for late contributions', function (): void {
        resolve(CreateFineRule::class)->handle('Noise', FineRuleType::Custom, null, 500);
    })->throws(InvalidFine::class, 'Only late-contribution fines can be a percentage');

    it('ties late-contribution rules, and only them, to a schedule', function (): void {
        expect(fn () => resolve(CreateFineRule::class)->handle('Late', FineRuleType::LateContribution, Money::parse('100')))
            ->toThrow(InvalidFine::class, 'needs the contribution schedule')
            ->and(fn () => resolve(CreateFineRule::class)->handle('Absent', FineRuleType::Absence, Money::parse('100'), null, $this->monthly))
            ->toThrow(InvalidFine::class, 'Only late-contribution fines watch');
    });

    it('refuses zero amounts and out-of-range grace days', function (): void {
        expect(fn (): FineRule => lateRule($this->monthly, '0'))->toThrow(InvalidFine::class, 'more than zero')
            ->and(fn (): FineRule => lateRule($this->monthly, null, 0))->toThrow(InvalidFine::class, 'more than zero')
            ->and(fn (): FineRule => lateRule($this->monthly, grace: 61))->toThrow(InvalidFine::class, 'between 0 and 60');
    });

    it('starts today unless told otherwise', function (): void {
        $rule = resolve(CreateFineRule::class)->handle('Late', FineRuleType::LateContribution, Money::parse('50'), null, $this->monthly);

        expect($rule->starts_on->toDateString())->toBe('2026-04-10')
            ->and($rule->active)->toBeTrue();
    });
});

describe('charging by hand', function (): void {
    it('posts the fine to the member and to fines income', function (): void {
        $member = fineMember();

        $fine = resolve(ChargeFine::class)->handle(
            $member, Money::parse('250'), 'Came to the meeting drunk', CarbonImmutable::parse('2026-04-09'), $this->treasurer,
        );

        $ledger = resolve(LedgerService::class);
        expect($fine->status)->toBe(FineStatus::Outstanding)
            ->and($fine->charged_by)->toBe($this->treasurer->getKey())
            ->and($fine->journalEntry->type)->toBe(EntryType::FineCharged)
            ->and($fine->journalEntry->created_by)->toBe($this->treasurer->user_id)
            ->and($fine->journalEntry->effective_date->toDateString())->toBe('2026-04-09')
            ->and($ledger->balance(AccountCode::FinesReceivable, $member)->equals(Money::parse('250')))->toBeTrue()
            ->and($ledger->balance(AccountCode::FinesIncome)->equals(Money::parse('250')))->toBeTrue()
            ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
    });

    it('refuses an empty reason, a zero amount, a future date and someone who has left', function (): void {
        $member = fineMember();
        $left = Membership::factory()->status(MembershipStatus::Exited)->create();
        $charge = fn (Membership $m, string $amount, string $reason, string $on) => resolve(ChargeFine::class)->handle($m, Money::parse($amount), $reason, CarbonImmutable::parse($on));

        expect(fn () => $charge($member, '100', '  ', '2026-04-09'))->toThrow(InvalidFine::class, 'Say what the fine is for')
            ->and(fn () => $charge($member, '0', 'Late', '2026-04-09'))->toThrow(InvalidFine::class, 'more than zero')
            ->and(fn () => $charge($member, '100', 'Late', '2026-04-11'))->toThrow(InvalidFine::class, 'future')
            ->and(fn () => $charge($left, '100', 'Late', '2026-04-09'))->toThrow(InvalidFine::class, 'not active')
            ->and(Fine::query()->count())->toBe(0);
    });
});

describe('the daily run for late contributions', function (): void {
    beforeEach(function (): void {
        // Officials owe contributions like everyone else; this one pays on time, so only the five below matter.
        pays($this->treasurer, $this->monthly, ['2026-01-05' => '1000', '2026-02-05' => '1000', '2026-03-05' => '1000', '2026-04-05' => '1000']);

        $this->onTime = fineMember();
        pays($this->onTime, $this->monthly, ['2026-01-05' => '1000', '2026-02-05' => '1000', '2026-03-05' => '1000', '2026-04-05' => '1000']);

        $this->never = fineMember();

        $this->part = fineMember();
        pays($this->part, $this->monthly, ['2026-01-05' => '1000', '2026-02-05' => '1000', '2026-03-05' => '500']);

        // March arrives two days after its deadline (5 Mar + 2 grace days); April is on time.
        $this->late = fineMember();
        pays($this->late, $this->monthly, ['2026-01-05' => '1000', '2026-02-05' => '1000', '2026-03-09' => '1000', '2026-04-06' => '1000']);

        // Never paid January, so March's payment covers January first and February, March and April stay open.
        $this->behind = fineMember();
        pays($this->behind, $this->monthly, ['2026-03-04' => '1000']);

        $this->rule = lateRule($this->monthly);
    });

    it('fines each period still not fully paid when its grace days ran out, the day after', function (): void {
        expect(applyFines())->toBe(7)
            ->and(finesOf($this->onTime))->toBe([])
            ->and(finesOf($this->never))->toBe(['2026-03-05' => '2026-03-08', '2026-04-05' => '2026-04-08'])
            ->and(finesOf($this->part))->toBe(['2026-03-05' => '2026-03-08', '2026-04-05' => '2026-04-08'])
            ->and(finesOf($this->late))->toBe(['2026-03-05' => '2026-03-08'])
            ->and(finesOf($this->behind))->toBe(['2026-03-05' => '2026-03-08', '2026-04-05' => '2026-04-08']);
    });

    it('never reaches back before the rule started', function (): void {
        applyFines();

        // February's deadline (7 Feb) is before 1 March, so nobody is fined for it, not even the member who never paid.
        expect(Fine::query()->whereHas('period', fn ($q) => $q->whereDate('due_on', '<', '2026-03-01'))->count())->toBe(0);
    });

    it('charges each fine once however often it runs', function (): void {
        applyFines();

        expect(applyFines())->toBe(0)
            ->and(applyFines('2026-04-11'))->toBe(0)
            ->and(Fine::query()->count())->toBe(7)
            ->and($this->rule->refresh()->applied_through->toDateString())->toBe('2026-04-10');
    });

    it('gives the same answer when it runs late', function (): void {
        // Nothing ran in March; the first run is on 10 April and still sees March as the deadline saw it.
        applyFines('2026-04-10');

        expect(finesOf($this->late))->toBe(['2026-03-05' => '2026-03-08']);
    });

    it('posts every fine and keeps the ledger balanced', function (): void {
        applyFines();

        $ledger = resolve(LedgerService::class);
        expect($ledger->balance(AccountCode::FinesReceivable, $this->never)->equals(Money::parse('200')))->toBeTrue()
            ->and($ledger->balance(AccountCode::FinesIncome)->equals(Money::parse('700')))->toBeTrue()
            ->and(resolve(LedgerVerifier::class)->drift())->toBe([])
            ->and(resolve(LedgerVerifier::class)->trialBalanceMinor())->toBe(0);
    });

    it('leaves out members who joined after the due date or have left', function (): void {
        $newcomer = fineMember('2026-04-06');
        $left = Membership::factory()->status(MembershipStatus::Exited)->create(['joined_at' => '2025-12-01']);

        applyFines();

        expect(finesOf($newcomer))->toBe([])
            ->and(finesOf($left))->toBe([]);
    });

    it('does nothing for a rule that is off, and switching it back on does not fine the days it was off', function (): void {
        $update = fn (bool $active) => resolve(UpdateFineRule::class)->handle($this->rule, $this->rule->name, Money::parse('100'), null, 2, $active);

        $update(false);
        expect(applyFines())->toBe(0);

        $update(true);
        expect(applyFines())->toBe(0)
            ->and(Fine::query()->count())->toBe(0);
    });

    it('can charge a share of what the period expected, from each member\'s own amount', function (): void {
        $this->rule->update(['active' => false]);
        $big = fineMember();
        ContributionScheduleOverride::query()->create([
            'schedule_id' => $this->monthly->getKey(), 'member_id' => $big->getKey(), 'amount_minor' => Money::parse('2000'),
        ]);
        lateRule($this->monthly, null, 1_000, startsOn: '2026-04-01');

        applyFines();

        expect(Fine::query()->where('member_id', $this->never->getKey())->sole()->amount_minor->equals(Money::parse('100')))->toBeTrue()
            ->and(Fine::query()->where('member_id', $big->getKey())->sole()->amount_minor->equals(Money::parse('200')))->toBeTrue();
    });

    it('runs from the scheduler for every group', function (): void {
        $this->artisan('fines:apply', ['--date' => '2026-04-10'])
            ->expectsOutput('Charged 7 fine(s).')
            ->assertSuccessful();

        $this->artisan('fines:apply', ['--date' => '2026-04-10'])
            ->expectsOutput('Charged 0 fine(s).');
    });
});
