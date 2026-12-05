<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Fines;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\DomainRuleViolation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Every step on the fines page: run the domain action, show a refused rule as a form error under `fines`, and go back
 * to the page with a toast.
 */
abstract class FineStepController extends Controller
{
    public function __construct(protected readonly CurrentGroup $currentGroup) {}

    /**
     * @param  callable(): mixed  $action
     */
    protected function step(callable $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (DomainRuleViolation $e) {
            throw ValidationException::withMessages(['fines' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $done]);

        return to_route('groups.fines.index', ['group' => $this->currentGroup->get()->id]);
    }
}
