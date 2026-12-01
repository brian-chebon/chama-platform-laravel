<?php

use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Loans\Schedule\LoanScheduleCalculator;
use App\Domain\Loans\Schedule\ScheduleRow;
use App\Domain\Shared\Money;

/**
 * @return list<array<string, mixed>>
 */
function loanVectors(): array
{
    $path = dirname(__DIR__, 3).'/docs/loan-test-vectors.json';

    return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR)['cases'];
}

it('reproduces every row of the shared loan test vectors', function (array $case): void {
    $schedule = (new LoanScheduleCalculator)->calculate(
        Money::ofMinor($case['principal_minor']),
        $case['rate_bp'],
        $case['term_months'],
        InterestMethod::from($case['method']),
    );

    expect(array_map(fn (ScheduleRow $row): array => $row->toArray(), $schedule->rows))->toBe($case['expected']['rows'])
        ->and($schedule->installment?->minor)->toBe($case['expected']['installment_minor'])
        ->and($schedule->totalInterest()->minor)->toBe($case['expected']['total_interest_minor'])
        ->and($schedule->totalPayable()->minor)->toBe($case['expected']['total_payable_minor']);
})->with(fn (): array => array_column(array_map(fn (array $case): array => [$case['id'], [$case]], loanVectors()), 1, 0));

it('always repays exactly the principal and ends at zero', function (InterestMethod $method): void {
    mt_srand(11);
    $calculator = new LoanScheduleCalculator;

    for ($i = 0; $i < 200; $i++) {
        $principal = Money::ofMinor(mt_rand(1, 100_000_000));
        $schedule = $calculator->calculate($principal, mt_rand(0, 2_000), mt_rand(1, 60), $method);
        $rows = $schedule->rows;

        expect(array_sum(array_map(fn (ScheduleRow $r): int => $r->principal->minor, $rows)))->toBe($principal->minor)
            ->and(end($rows)->balanceAfter->isZero())->toBeTrue();

        foreach ($rows as $row) {
            expect($row->principal->isNegative() || $row->interest->isNegative())->toBeFalse();
        }
    }
})->with(InterestMethod::cases());

it('refuses impossible loans', function (int $principal, int $bp, int $months): void {
    (new LoanScheduleCalculator)->calculate(Money::ofMinor($principal), $bp, $months, InterestMethod::Flat);
})->with([
    'zero principal' => [0, 100, 3],
    'negative rate' => [1000, -1, 3],
    'zero term' => [1000, 100, 0],
])->throws(InvalidArgumentException::class);
