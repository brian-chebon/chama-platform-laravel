<?php

declare(strict_types=1);

namespace App\Domain\Loans\Schedule;

use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Shared\Money;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Builds a loan's repayment schedule (SPEC §7) in whole cents.
 *
 * Everything is exact integer maths with HALF_UP rounding, so the PHP, Dart and JavaScript versions produce the same rows.
 * docs/loan-test-vectors.json holds the cases all three must reproduce.
 *
 * With r = rate_bp / 10000 per month:
 * - flat: total interest I = round(P × r × n). Each installment takes floor(P/n) principal and floor(I/n) interest, and
 *   the last takes what is left of each.
 * - reducing: payment A = round(P × r / (1 − (1 + r)^−n)), worked out exactly as
 *   P·b·(10000 + b)^n / (10000·((10000 + b)^n − 10000^n)) with b = rate_bp. Each month, interest = round(balance × r)
 *   and principal = A − interest; the last month's principal is whatever balance remains. A zero rate splits the
 *   principal evenly.
 */
final class LoanScheduleCalculator
{
    public function calculate(Money $principal, int $rateBp, int $termMonths, InterestMethod $method): LoanSchedule
    {
        if (! $principal->isPositive()) {
            throw new InvalidArgumentException('The principal must be more than zero.');
        }

        if ($rateBp < 0) {
            throw new InvalidArgumentException('The rate cannot be negative.');
        }

        if ($termMonths < 1) {
            throw new InvalidArgumentException('The term must be at least one month.');
        }

        return match (true) {
            $method === InterestMethod::Flat => $this->flat($principal, $rateBp, $termMonths),
            $rateBp === 0 => $this->interestFree($principal, $termMonths, $method),
            default => $this->reducing($principal, $rateBp, $termMonths),
        };
    }

    private function flat(Money $principal, int $rateBp, int $n): LoanSchedule
    {
        $interest = Money::ofMinor(self::halfUp(
            BigInteger::of($principal->minor)->multipliedBy($rateBp)->multipliedBy($n),
            BigInteger::of(10_000),
        ));

        $principalParts = $principal->splitEvenly($n);
        $interestParts = $interest->splitEvenly($n);
        $balance = $principal;
        $rows = [];

        foreach ($principalParts as $i => $part) {
            $balance = $balance->minus($part);
            $rows[] = new ScheduleRow($i + 1, $part, $interestParts[$i], $balance);
        }

        return new LoanSchedule(InterestMethod::Flat, $principal, $rateBp, $rows, null);
    }

    private function interestFree(Money $principal, int $n, InterestMethod $method): LoanSchedule
    {
        $balance = $principal;
        $rows = [];

        foreach ($principal->splitEvenly($n) as $i => $part) {
            $balance = $balance->minus($part);
            $rows[] = new ScheduleRow($i + 1, $part, Money::zero(), $balance);
        }

        return new LoanSchedule($method, $principal, 0, $rows, null);
    }

    private function reducing(Money $principal, int $rateBp, int $n): LoanSchedule
    {
        $growth = BigInteger::of(10_000 + $rateBp)->power($n);
        $installment = Money::ofMinor(self::halfUp(
            BigInteger::of($principal->minor)->multipliedBy($rateBp)->multipliedBy($growth),
            BigInteger::of(10_000)->multipliedBy($growth->minus(BigInteger::of(10_000)->power($n))),
        ));

        $balance = $principal;
        $rows = [];

        for ($i = 1; $i <= $n; $i++) {
            $interest = Money::ofMinor(self::halfUp(BigInteger::of($balance->minor)->multipliedBy($rateBp), BigInteger::of(10_000)));
            $part = $i === $n ? $balance : $installment->minus($interest);
            $balance = $balance->minus($part);
            $rows[] = new ScheduleRow($i, $part, $interest, $balance);
        }

        return new LoanSchedule(InterestMethod::Reducing, $principal, $rateBp, $rows, $installment);
    }

    /**
     * numerator / denominator rounded to the nearest integer, halves away from zero. Both are non-negative here.
     */
    private static function halfUp(BigInteger $numerator, BigInteger $denominator): int
    {
        return $numerator->toBigDecimal()->dividedBy($denominator, 0, RoundingMode::HalfUp)->toInt();
    }
}
