<?php

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Actions\VoidContribution;
use App\Domain\Contributions\ContributionArrears;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionPeriod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Contributions\Models\ContributionScheduleOverride;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;

uses(InteractsWithGroups::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    $this->member = Membership::factory()->create(['joined_at' => '2025-12-01']);
    $this->monthly = app(CreateSchedule::class)->handle(
        'Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'),
    );
});

function record(Membership $member, ContributionSchedule $schedule, string $amount, string $on = '2026-04-01', PaymentMethod $method = PaymentMethod::Cash, ?string $key = null): Contribution
{
    return app(RecordContribution::class)->handle(
        $member, $schedule, Money::parse($amount), $method, CarbonImmutable::parse($on), null, $key,
    );
}

describe('periods', function () {
    it('creates monthly periods up to today, once', function () {
        expect(app(GeneratePeriods::class)->handle($this->monthly, CarbonImmutable::now()))->toBe(4)
            ->and(app(GeneratePeriods::class)->handle($this->monthly, CarbonImmutable::now()))->toBe(0)
            ->and(ContributionPeriod::query()->orderBy('due_on')->pluck('due_on')->map->toDateString()->all())
            ->toBe(['2026-01-05', '2026-02-05', '2026-03-05', '2026-04-05'])
            ->and(ContributionPeriod::query()->orderBy('due_on')->value('label'))->toBe('Jan 2026');
    });

    it('moves a due day past the end of a short month to its last day', function () {
        $schedule = app(CreateSchedule::class)->handle(
            'End of month', Money::parse('500'), Frequency::Monthly, 31, CarbonImmutable::parse('2026-01-01'),
        );

        app(GeneratePeriods::class)->handle($schedule, CarbonImmutable::parse('2026-04-30'));

        expect($schedule->periods()->orderBy('due_on')->pluck('due_on')->map->toDateString()->all())
            ->toBe(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30']);
    });

    it('creates weekly and biweekly periods on the due weekday', function (Frequency $frequency, array $expected) {
        // 2026-03-01 is a Sunday; due day 5 is Friday.
        $schedule = app(CreateSchedule::class)->handle(
            'Weekly', Money::parse('200'), $frequency, 5, CarbonImmutable::parse('2026-03-01'),
        );

        app(GeneratePeriods::class)->handle($schedule, CarbonImmutable::parse('2026-03-31'));

        expect($schedule->periods()->orderBy('due_on')->pluck('due_on')->map->toDateString()->all())->toBe($expected);
    })->with([
        'weekly' => [Frequency::Weekly, ['2026-03-06', '2026-03-13', '2026-03-20', '2026-03-27']],
        'biweekly' => [Frequency::Biweekly, ['2026-03-06', '2026-03-20']],
    ]);

    it('stops at the schedule end date', function () {
        $schedule = app(CreateSchedule::class)->handle(
            'Short', Money::parse('100'), Frequency::Monthly, 1, CarbonImmutable::parse('2026-01-01'),
            endsOn: CarbonImmutable::parse('2026-02-15'),
        );

        expect(app(GeneratePeriods::class)->handle($schedule, CarbonImmutable::now()))->toBe(2);
    });

    it('rejects due days that do not fit the frequency', function (Frequency $frequency, ?int $day) {
        app(CreateSchedule::class)->handle('Bad', Money::parse('100'), $frequency, $day, CarbonImmutable::now());
    })->with([
        [Frequency::Weekly, 0], [Frequency::Weekly, 8], [Frequency::Weekly, null],
        [Frequency::Monthly, 0], [Frequency::Monthly, 32],
    ])->throws(InvalidContribution::class, 'Invalid due day');

    it('only lets contributions credit member-facing accounts', function () {
        app(CreateSchedule::class)->handle(
            'Wrong', Money::parse('100'), Frequency::Monthly, 1, CarbonImmutable::now(), AccountCode::FeesIncome,
        );
    })->throws(InvalidContribution::class, 'not 4200');

    it('generates periods for every group from the command', function () {
        $this->artisan('contributions:generate-periods')->expectsOutputToContain('Created 4 period(s)')->assertSuccessful();
    });
});

describe('recording', function () {
    it('posts cash to the treasurer and credits the member\'s savings', function () {
        $contribution = record($this->member, $this->monthly, '1500');
        $ledger = app(LedgerService::class);

        expect($contribution->journal_entry_id)->not->toBeNull()
            ->and($contribution->journalEntry->effective_date->toDateString())->toBe('2026-04-01')
            ->and($ledger->balance(AccountCode::CashWithTreasurer)->minor)->toBe(150_000)
            ->and($ledger->balance(AccountCode::MemberSavings, $this->member)->minor)->toBe(150_000);
    });

    it('posts M-Pesa contributions to the paybill account', function () {
        record($this->member, $this->monthly, '700', method: PaymentMethod::Mpesa);

        expect(app(LedgerService::class)->balance(AccountCode::MpesaPaybill)->minor)->toBe(70_000);
    });

    it('credits the welfare fund without a member line, but still counts the member as paid', function () {
        $welfare = app(CreateSchedule::class)->handle(
            'Welfare', Money::parse('300'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-04-01'), AccountCode::WelfareFund,
        );
        app(GeneratePeriods::class)->handle($welfare, CarbonImmutable::now());

        record($this->member, $welfare, '300');

        expect(app(LedgerService::class)->balance(AccountCode::WelfareFund)->minor)->toBe(30_000)
            ->and(app(ContributionArrears::class)->forMember($welfare, $this->member, CarbonImmutable::now())->arrears()->isZero())
            ->toBeTrue();
    });

    it('returns the first contribution when the same key is sent again', function () {
        $first = record($this->member, $this->monthly, '1000', key: '01JXOFFLINEMUTATION0000001');
        $again = record($this->member, $this->monthly, '1000', key: '01JXOFFLINEMUTATION0000001');

        expect($again->id)->toBe($first->id)
            ->and(Contribution::query()->count())->toBe(1)
            ->and(app(LedgerService::class)->balance(AccountCode::MemberSavings, $this->member)->minor)->toBe(100_000);
    });

    it('refuses a reused key with a different amount', function () {
        record($this->member, $this->monthly, '1000', key: 'k-1');
        record($this->member, $this->monthly, '9000', key: 'k-1');
    })->throws(InvalidContribution::class, 'already used');

    it('refuses bad contributions', function (Closure $call, string $message) {
        expect(fn () => $call($this))->toThrow(InvalidContribution::class, $message);
        expect(Contribution::query()->count())->toBe(0);
    })->with([
        'zero' => [fn ($t) => record($t->member, $t->monthly, '0'), 'more than zero'],
        'future date' => [fn ($t) => record($t->member, $t->monthly, '100', '2026-04-11'), 'in the future'],
        'suspended member' => [function ($t) {
            $t->member->update(['status' => MembershipStatus::Suspended]);

            return record($t->member, $t->monthly, '100');
        }, 'not active'],
        'inactive schedule' => [function ($t) {
            $t->monthly->update(['active' => false]);

            return record($t->member, $t->monthly, '100');
        }, 'not active'],
    ]);

    it('voids a contribution by reversing its entry', function () {
        $contribution = record($this->member, $this->monthly, '1000');

        app(VoidContribution::class)->handle($contribution, 'Recorded twice', $this->treasurer);

        expect($contribution->fresh()->isVoided())->toBeTrue()
            ->and($contribution->fresh()->void_reason)->toBe('Recorded twice')
            ->and(app(LedgerService::class)->balance(AccountCode::MemberSavings, $this->member)->isZero())->toBeTrue()
            ->and(app(LedgerVerifier::class)->drift())->toBe([]);
    });

    it('voids only once', function () {
        $contribution = record($this->member, $this->monthly, '1000');
        app(VoidContribution::class)->handle($contribution, 'Mistake');

        app(VoidContribution::class)->handle($contribution->fresh(), 'Again');
    })->throws(InvalidContribution::class, 'already voided');
});

describe('arrears', function () {
    beforeEach(function () {
        app(GeneratePeriods::class)->handle($this->monthly, CarbonImmutable::now());
    });

    it('is expected minus paid', function () {
        record($this->member, $this->monthly, '1500');

        $arrears = app(ContributionArrears::class)->forMember($this->monthly, $this->member, CarbonImmutable::now());

        expect($arrears->expected->format())->toBe('KES 4,000.00')
            ->and($arrears->paid->format())->toBe('KES 1,500.00')
            ->and($arrears->arrears()->format())->toBe('KES 2,500.00')
            ->and($arrears->advance()->isZero())->toBeTrue();
    });

    it('shows paying ahead as an advance', function () {
        record($this->member, $this->monthly, '4500');

        $arrears = app(ContributionArrears::class)->forMember($this->monthly, $this->member, CarbonImmutable::now());

        expect($arrears->arrears()->isZero())->toBeTrue()
            ->and($arrears->advance()->format())->toBe('KES 500.00');
    });

    it('uses a member\'s override amount', function () {
        ContributionScheduleOverride::query()->create([
            'schedule_id' => $this->monthly->id, 'member_id' => $this->member->id, 'amount_minor' => Money::parse('600'),
        ]);

        $arrears = app(ContributionArrears::class)->forMember($this->monthly->fresh(), $this->member, CarbonImmutable::now());

        expect($arrears->expected->format())->toBe('KES 2,400.00');
    });

    it('does not expect payments from before a member joined', function () {
        $newcomer = Membership::factory()->create(['joined_at' => '2026-03-01']);

        $arrears = app(ContributionArrears::class)->forMember($this->monthly, $newcomer, CarbonImmutable::now());

        expect($arrears->expected->format())->toBe('KES 2,000.00');
    });

    it('stops counting voided contributions', function () {
        $contribution = record($this->member, $this->monthly, '4000');
        app(VoidContribution::class)->handle($contribution, 'Bounced');

        $arrears = app(ContributionArrears::class)->forMember($this->monthly, $this->member, CarbonImmutable::now());

        expect($arrears->arrears()->format())->toBe('KES 4,000.00');
    });

    it('lists every active member for a schedule and leaves out exited ones', function () {
        Membership::factory()->status(MembershipStatus::Exited)->create();

        $all = app(ContributionArrears::class)->forSchedule($this->monthly, CarbonImmutable::now());

        expect($all)->toHaveCount(2)->toHaveKeys([$this->member->id, $this->treasurer->id]);
    });
});
