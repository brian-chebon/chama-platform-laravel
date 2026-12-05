<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reconciliation;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Shared\DomainRuleViolation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Every step on the reconciliation page: officials only; run the domain action, show a refused rule as a form error
 * under `reconciliation`, and go back to the page with a toast.
 */
abstract class ReconciliationStepController extends Controller
{
    public function __construct(protected readonly CurrentGroup $currentGroup) {}

    /**
     * @param  callable(): mixed  $action
     */
    protected function step(callable $action, string $done): RedirectResponse
    {
        Gate::authorize('viewAny', ReconciliationIssue::class);

        try {
            $action();
        } catch (DomainRuleViolation $e) {
            throw ValidationException::withMessages(['reconciliation' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $done]);

        return $this->back();
    }

    protected function back(): RedirectResponse
    {
        return to_route('groups.reconciliation.index', ['group' => $this->currentGroup->get()->id]);
    }
}
