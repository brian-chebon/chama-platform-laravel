<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Approvals\TwoOfficials;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Enums\IssueOutcome;
use App\Domain\Payments\Exceptions\IssueNotResolvable;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Payments\ReceiptCodes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * An official (the maker) proposes how to close a reconciliation issue: a stuck prompt was paid (with the receipt from
 * the M-Pesa statement) or wasn't, a missing receipt is this one, or a difference is explained. A different official
 * decides (SPEC §10, ADR 0011). Allocations have their own request, RequestReceiptAllocation.
 */
final readonly class RequestIssueResolution
{
    public function __construct(
        private TwoOfficials $twoOfficials,
        private ReceiptCodes $receipts,
        private CurrentGroup $currentGroup,
    ) {}

    /**
     * @throws IssueNotResolvable
     * @throws ApprovalRefused
     */
    public function handle(
        ReconciliationIssue $issue,
        Membership $maker,
        IssueOutcome $outcome,
        string $reason,
        ?string $receipt = null,
        ?CarbonImmutable $paidOn = null,
    ): Approval {
        return DB::transaction(function () use ($issue, $maker, $outcome, $reason, $receipt, $paidOn): Approval {
            $locked = ReconciliationIssue::query()->lockForUpdate()->whereKey($issue->getKey())->firstOrFail();

            if (! $locked->isOpen()) {
                throw IssueNotResolvable::notOpen();
            }

            if ($locked->type->isAllocation()) {
                throw IssueNotResolvable::byAllocation();
            }

            if (! in_array($outcome, $locked->type->outcomes(), true)) {
                throw IssueNotResolvable::outcome();
            }

            $details = ['outcome' => $outcome->value];

            if ($outcome->needsReceipt()) {
                $details['receipt'] = $this->receipts->unused($receipt ?? '');
            }

            if ($outcome === IssueOutcome::Paid) {
                $details['paid_on'] = $this->paidOn($locked, $paidOn);
            }

            return $this->twoOfficials->request($locked, ApprovalAction::IssueResolution, $maker, $reason, $details);
        });
    }

    /**
     * A stuck prompt can only have been paid if it reached a phone, on a day between the prompt and today.
     */
    private function paidOn(ReconciliationIssue $issue, ?CarbonImmutable $paidOn): string
    {
        $request = $issue->subject;

        if (! $request instanceof MpesaStkRequest) {
            throw IssueNotResolvable::outcome();
        }

        if ($request->checkout_request_id === null) {
            throw IssueNotResolvable::neverSent();
        }

        $timezone = $this->currentGroup->get()->timezone;
        $day = $paidOn?->setTimezone($timezone)->toDateString();
        $sent = CarbonImmutable::instance($request->created_at ?? now())->setTimezone($timezone)->toDateString();

        if ($day === null || $day < $sent || $day > CarbonImmutable::now($timezone)->toDateString()) {
            throw IssueNotResolvable::paidOn();
        }

        return $day;
    }
}
