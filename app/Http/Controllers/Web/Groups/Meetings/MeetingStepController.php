<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Meetings;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Shared\DomainRuleViolation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Every step on a meeting's page: run the domain action, show a refused rule as a form error under `meeting`, and go
 * back to the meeting with a toast.
 */
abstract class MeetingStepController extends Controller
{
    public function __construct(protected readonly CurrentGroup $currentGroup) {}

    /**
     * @param  callable(): mixed  $action
     */
    protected function step(Meeting $meeting, callable $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (DomainRuleViolation $e) {
            throw ValidationException::withMessages(['meeting' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $done]);

        return to_route('groups.meetings.show', ['group' => $this->currentGroup->get()->id, 'meeting' => $meeting->id]);
    }
}
