<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Actions\SaveLoanProduct;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\Models\LoanProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveLoanProductRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The chairperson and treasurer set up loan products (SPEC §7) from the loans page.
 */
final class LoanProductController extends Controller
{
    public function store(SaveLoanProductRequest $request, SaveLoanProduct $save, CurrentGroup $currentGroup): RedirectResponse
    {
        Gate::authorize('create', LoanProduct::class);

        return $this->save($request, $save, $currentGroup, null);
    }

    public function update(SaveLoanProductRequest $request, LoanProduct $product, SaveLoanProduct $save, CurrentGroup $currentGroup): RedirectResponse
    {
        Gate::authorize('update', $product);

        return $this->save($request, $save, $currentGroup, $product);
    }

    private function save(SaveLoanProductRequest $request, SaveLoanProduct $save, CurrentGroup $currentGroup, ?LoanProduct $product): RedirectResponse
    {
        try {
            $saved = $save->handle($request->terms(), $product);
        } catch (InvalidLoan $e) {
            throw ValidationException::withMessages(['product' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved the loan product :name.', ['name' => $saved->name])]);

        return to_route('groups.loans.index', ['group' => $currentGroup->get()->id]);
    }
}
