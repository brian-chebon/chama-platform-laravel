<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CreateScheduleRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;

/**
 * POST /groups/{group}/schedules: the chairperson or treasurer sets up a contribution schedule (SPEC §6). Its periods
 * up to today are made at once, so arrears show straight away; the daily job keeps making the rest.
 */
final class ContributionScheduleController extends Controller
{
    public function store(
        CreateScheduleRequest $request,
        CreateSchedule $createSchedule,
        GeneratePeriods $generatePeriods,
        CurrentGroup $currentGroup,
    ): RedirectResponse {
        Gate::authorize('create', ContributionSchedule::class);

        $group = $currentGroup->get();

        try {
            $amount = $request->amount();
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount in shillings, such as 1,500 or 1500.50.')]);
        }

        try {
            $schedule = DB::transaction(function () use ($request, $createSchedule, $generatePeriods, $group, $amount): ContributionSchedule {
                $schedule = $createSchedule->handle(
                    $request->name(),
                    $amount,
                    $request->frequency(),
                    $request->dueDay(),
                    $request->startsOn($group->timezone),
                    $request->account(),
                );

                $generatePeriods->handle($schedule, CarbonImmutable::now($group->timezone)->startOfDay());

                return $schedule;
            });
        } catch (InvalidContribution $e) {
            throw ValidationException::withMessages(['due_day' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Created the schedule :name.', ['name' => $schedule->name])]);

        return to_route('groups.contributions.index', ['group' => $group->id, 'schedule' => $schedule->id]);
    }
}
