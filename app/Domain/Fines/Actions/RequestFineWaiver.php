<?php

declare(strict_types=1);

namespace App\Domain\Fines\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Models\Membership;
use Illuminate\Support\Facades\DB;

/**
 * An official asks to waive a fine (SPEC §4, §6). Nothing changes until a different official approves it
 * (DecideFineWaiver).
 */
final readonly class RequestFineWaiver
{
    public function __construct(private TwoOfficials $twoOfficials) {}

    /**
     * @throws InvalidFine
     * @throws ApprovalRefused
     */
    public function handle(Fine $fine, Membership $maker, string $reason): Approval
    {
        return DB::transaction(function () use ($fine, $maker, $reason): Approval {
            $locked = Fine::query()->lockForUpdate()->whereKey($fine->getKey())->firstOrFail();

            if (! $locked->isOutstanding()) {
                throw InvalidFine::notOutstanding();
            }

            // Waiving reverses the whole charge, which would undo money already received.
            if ($locked->paid_minor->isPositive()) {
                throw InvalidFine::partlyPaid();
            }

            return $this->twoOfficials->request($locked, ApprovalAction::FineWaiver, $maker, $reason);
        });
    }
}
