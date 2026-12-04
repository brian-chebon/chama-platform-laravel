<?php

declare(strict_types=1);

namespace App\Domain\Fines\Actions;

use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * Changes a rule's name, amount, grace days or whether it is on. Its type and schedule stay: a different kind of rule
 * is a new rule, so the fines already charged keep pointing at what they were charged under.
 *
 * Changes apply to deadlines from now on; fines already charged stay as they are.
 */
final readonly class UpdateFineRule
{
    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * @throws InvalidFine
     */
    public function handle(FineRule $rule, string $name, ?Money $amount, ?int $rateBp, int $graceDays, bool $active): FineRule
    {
        CreateFineRule::check($rule->type, $amount, $rateBp, $graceDays);

        $attributes = [
            'name' => trim($name),
            'amount_minor' => $amount,
            'rate_bp' => $rateBp,
            'grace_days' => $graceDays,
            'active' => $active,
        ];

        // Switched back on: start from today, so the days it was off are not fined after the fact.
        if ($active && ! $rule->active) {
            $attributes['applied_through'] = CarbonImmutable::now($this->currentGroup->get()->timezone)->subDay()->toDateString();
        }

        $rule->fill($attributes)->save();

        return $rule;
    }
}
