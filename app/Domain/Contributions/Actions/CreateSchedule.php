<?php

declare(strict_types=1);

namespace App\Domain\Contributions\Actions;

use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

final class CreateSchedule
{
    private const array ALLOWED_ACCOUNTS = [
        AccountCode::MemberSavings,
        AccountCode::MerryGoRoundPot,
        AccountCode::WelfareFund,
    ];

    public function handle(
        string $name,
        Money $amount,
        Frequency $frequency,
        ?int $dueDay,
        CarbonImmutable $startsOn,
        AccountCode $account = AccountCode::MemberSavings,
        ?CarbonImmutable $endsOn = null,
    ): ContributionSchedule {
        if (! $amount->isPositive()) {
            throw InvalidContribution::notPositive();
        }

        if (! in_array($account, self::ALLOWED_ACCOUNTS, true)) {
            throw InvalidContribution::unsupportedAccount($account->value);
        }

        $this->checkDueDay($frequency, $dueDay);

        return ContributionSchedule::query()->create([
            'name' => $name,
            'amount_minor' => $amount,
            'frequency' => $frequency,
            'due_day' => $frequency === Frequency::PerMeeting ? null : $dueDay,
            'account_code' => $account->value,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'active' => true,
        ]);
    }

    private function checkDueDay(Frequency $frequency, ?int $dueDay): void
    {
        match ($frequency) {
            Frequency::Weekly, Frequency::Biweekly => $dueDay !== null && $dueDay >= 1 && $dueDay <= 7
                ?: throw InvalidContribution::dueDay('weekly schedules need an ISO weekday from 1 (Monday) to 7 (Sunday).'),
            Frequency::Monthly => $dueDay !== null && $dueDay >= 1 && $dueDay <= 31
                ?: throw InvalidContribution::dueDay('monthly schedules need a day of the month from 1 to 31.'),
            Frequency::PerMeeting => true,
        };
    }
}
