<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Fines;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Actions\CreateFineRule;
use App\Domain\Fines\Actions\UpdateFineRule;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Shared\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The group's rules, set by the chairperson or the treasurer: `store` adds one, `update` switches it on or off.
 */
final class FineRuleController extends FineStepController
{
    public function store(Request $request, CreateFineRule $create): RedirectResponse
    {
        Gate::authorize('manageRules', Fine::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::enum(FineRuleType::class)],
            'amount' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'rate_percent' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'schedule_id' => ['nullable', 'string', 'size:26'],
            'grace_days' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);
        $schedule = filled($data['schedule_id'] ?? null)
            ? (ContributionSchedule::query()->find((string) $data['schedule_id']) ?? throw ValidationException::withMessages(['schedule_id' => __("Choose one of this group's schedules.")]))
            : null;

        return $this->step(fn (): FineRule => $create->handle(
            (string) $data['name'],
            FineRuleType::from((string) $data['type']),
            filled($data['amount'] ?? null) ? Money::parse((string) $data['amount']) : null,
            filled($data['rate_percent'] ?? null) ? (int) round((float) $data['rate_percent'] * 100) : null,
            $schedule,
            (int) ($data['grace_days'] ?? 0),
        ), __('The rule is added.'));
    }

    public function update(Request $request, FineRule $rule, UpdateFineRule $update): RedirectResponse
    {
        Gate::authorize('manageRules', Fine::class);
        $active = (bool) $request->validate(['active' => ['required', 'boolean']])['active'];

        return $this->step(
            fn (): FineRule => $update->handle($rule, $rule->name, $rule->amount_minor, $rule->rate_bp, $rule->grace_days, $active),
            $active ? __('The rule is on.') : __('The rule is off.'),
        );
    }
}
