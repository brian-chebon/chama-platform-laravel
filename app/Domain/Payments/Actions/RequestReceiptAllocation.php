<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Payments\Exceptions\ReceiptNotAllocatable;
use App\Domain\Payments\HeldInSuspense;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * An official (the maker) proposes whose contribution a payment held in 2900 is: a member and a schedule, with a
 * reason. Nothing moves until a different official approves (SPEC §4 and §10, ADR 0009). The payment is a paybill or
 * till receipt, or a paid prompt whose member left while it was open.
 */
final readonly class RequestReceiptAllocation
{
    public function __construct(private TwoOfficials $twoOfficials) {}

    /**
     * @throws ReceiptNotAllocatable
     * @throws ApprovalRefused
     */
    public function handle(HeldInSuspense&Model $payment, Membership $maker, Membership $member, ContributionSchedule $schedule, string $reason): Approval
    {
        return DB::transaction(function () use ($payment, $maker, $member, $schedule, $reason): Approval {
            $locked = $payment->newQuery()->lockForUpdate()->whereKey($payment->getKey())->firstOrFail();

            if (! $locked->isUnallocated()) {
                throw ReceiptNotAllocatable::notUnallocated();
            }

            // Checked again on approval, but saying so now saves the checker a request that can only fail.
            if (! $member->isActive()) {
                throw ReceiptNotAllocatable::memberCannotContribute($member->member_no);
            }

            if (! $schedule->active) {
                throw ReceiptNotAllocatable::scheduleClosed($schedule->name);
            }

            return $this->twoOfficials->request($locked, ApprovalAction::ReceiptAllocation, $maker, $reason, [
                'member_id' => $member->getKey(),
                'schedule_id' => $schedule->getKey(),
            ]);
        });
    }
}
