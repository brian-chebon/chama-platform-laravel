<?php

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Actions\VoidContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Shared\Money;
use App\Domain\Statements\MemberStatement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-05-31 12:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->member = Membership::factory()
        ->for(User::factory()->create(['name' => 'Wanjiku Test']))
        ->create(['member_no' => '0042']);
    $schedule = resolve(CreateSchedule::class)->handle(
        'Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'),
    );
    $pay = fn (string $amount, string $on) => resolve(RecordContribution::class)->handle(
        $this->member, $schedule, Money::parse($amount), PaymentMethod::Cash, CarbonImmutable::parse($on),
    );

    $pay('1000', '2026-03-05');
    $pay('1000', '2026-04-05');
    $this->wrong = $pay('2500', '2026-05-02');
    $pay('1200', '2026-05-05');
    resolve(VoidContribution::class)->handle($this->wrong, 'Wrong amount');
});

it('builds a savings section with opening, running and closing balances', function (): void {
    $statement = resolve(MemberStatement::class)->build(
        $this->member, CarbonImmutable::parse('2026-04-01'), CarbonImmutable::parse('2026-05-31'),
    );

    expect($statement['member'])->toBe(['id' => $this->member->id, 'member_no' => '0042', 'name' => 'Wanjiku Test'])
        ->and($statement['accounts'])->toHaveCount(1);

    $savings = $statement['accounts'][0];

    expect($savings['code'])->toBe('2000')
        ->and($savings['opening']->format())->toBe('KES 1,000.00')
        ->and(array_map(fn (array $l): array => [$l['date'], $l['amount']->minor, $l['balance']->minor], $savings['lines']))->toBe([
            ['2026-04-05', 100_000, 200_000],
            ['2026-05-02', 250_000, 450_000],
            ['2026-05-05', 120_000, 570_000],
            ['2026-05-31', -250_000, 320_000],
        ])
        ->and($savings['closing']->format())->toBe('KES 3,200.00')
        ->and($savings['lines'][3]['type'])->toBe('reversal');
});

it('adds a loans section with the balance owed as a positive number', function (): void {
    resolve(LedgerService::class)->post(new EntryData(EntryType::LoanDisbursed, 'Loan', [
        LineData::debit(AccountCode::LoansReceivable, Money::parse('5000'), $this->member),
        LineData::credit(AccountCode::CashWithTreasurer, Money::parse('5000')),
    ], effectiveDate: CarbonImmutable::parse('2026-05-10')));

    $statement = resolve(MemberStatement::class)->build(
        $this->member, CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-31'),
    );

    $loans = collect($statement['accounts'])->firstWhere('code', '1100');

    expect($loans['closing']->format())->toBe('KES 5,000.00');
});

it('leaves out accounts with no balance and no activity', function (): void {
    $statement = resolve(MemberStatement::class)->build(
        $this->member, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-02-28'),
    );

    expect($statement['accounts'])->toBe([]);
});

it('shows only this member\'s lines', function (): void {
    $other = $this->createMember();
    resolve(LedgerService::class)->post($this->cashContribution($other, 999_00));

    $statement = resolve(MemberStatement::class)->build(
        $this->member, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-05-31'),
    );

    expect($statement['accounts'][0]['closing']->format())->toBe('KES 3,200.00');
});
