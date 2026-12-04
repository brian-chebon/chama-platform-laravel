<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Models\Loan;
use App\Domain\Shared\DomainRuleViolation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * What every step on a loan page does: run the domain action, show a refused rule as a form error under `loan`, and on
 * success go back to the loan with a toast.
 */
abstract class LoanStepController extends Controller
{
    public function __construct(protected readonly CurrentGroup $currentGroup) {}

    /**
     * @param  callable(): mixed  $action
     */
    protected function step(Loan $loan, callable $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (DomainRuleViolation $e) {
            throw ValidationException::withMessages(['loan' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $done]);

        return to_route('groups.loans.show', ['group' => $this->currentGroup->get()->id, 'loan' => $loan->id]);
    }
}
