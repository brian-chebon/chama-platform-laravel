<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Reconciliation;

use App\Domain\Payments\Jobs\ReconcileGroupPayments;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Http\RedirectResponse;

/**
 * "Check now": an official asks for a reconciliation outside the nightly run (SPEC §10). Queued, once per group at a
 * time.
 */
final class ReconciliationRunController extends ReconciliationStepController
{
    public function store(): RedirectResponse
    {
        return $this->step(
            fn (): PendingDispatch => dispatch(new ReconcileGroupPayments($this->currentGroup->get()->id, $this->currentGroup->membership()->id)),
            __('Checking against M-Pesa. Refresh the page in a minute to see what was found.'),
        );
    }
}
