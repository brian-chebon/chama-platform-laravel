<?php

declare(strict_types=1);

namespace App\Domain\Fines\Actions;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * Adds a fine rule to the current group (SPEC §6).
 *
 * A rule only fines deadlines from [startsOn] (today by default) onwards, so adding one never charges a year of old
 * periods at the next run.
 */
final readonly class CreateFineRule
{
    public const int MAX_GRACE_DAYS = 60;

    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * @throws InvalidFine
     */
    public function handle(
        string $name,
        FineRuleType $type,
        ?Money $amount,
        ?int $rateBp = null,
        ?ContributionSchedule $schedule = null,
        int $graceDays = 0,
        ?CarbonImmutable $startsOn = null,
    ): FineRule {
        self::check($type, $amount, $rateBp, $graceDays);

        if ($type === FineRuleType::LateContribution && ! $schedule instanceof ContributionSchedule) {
            throw InvalidFine::scheduleRequired();
        }

        if ($type !== FineRuleType::LateContribution && $schedule instanceof ContributionSchedule) {
            throw InvalidFine::scheduleNotAllowed();
        }

        $today = CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();

        return FineRule::query()->create([
            'name' => trim($name),
            'type' => $type,
            'amount_minor' => $amount,
            'rate_bp' => $rateBp,
            'schedule_id' => $schedule?->getKey(),
            'grace_days' => $graceDays,
            'starts_on' => ($startsOn ?? $today)->toDateString(),
            'active' => true,
        ]);
    }

    /**
     * The checks a rule's amount and grace days must pass, shared with UpdateFineRule.
     *
     * @throws InvalidFine
     */
    public static function check(FineRuleType $type, ?Money $amount, ?int $rateBp, int $graceDays): void
    {
        // Exactly one of the two: a fixed amount, or a rate.
        if ($amount instanceof Money !== ($rateBp === null)) {
            throw InvalidFine::amountOrRate();
        }

        if ($rateBp !== null && ! $type->allowsRate()) {
            throw InvalidFine::rateNotAllowed();
        }

        if (($amount instanceof Money && ! $amount->isPositive()) || ($rateBp !== null && $rateBp < 1)) {
            throw InvalidFine::notPositive();
        }

        if ($graceDays < 0 || $graceDays > self::MAX_GRACE_DAYS) {
            throw InvalidFine::graceDays(self::MAX_GRACE_DAYS);
        }
    }
}
