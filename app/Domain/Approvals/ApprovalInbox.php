<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Models\Membership;
use App\Domain\Loans\Models\Loan;
use App\Domain\MerryGoRound\Models\MgrSlot;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Shared\Money;

/**
 * The officials' approvals inbox (SPEC §1, §16): every request still waiting for a second official, oldest first, with
 * whom and how much it is about. The ones another official made are this official's to decide; their own wait for
 * someone else, since the maker never checks their own request.
 *
 * @phpstan-type Row array{id: string, action: string, member: string|null, amount: Money|null, issue: string|null, reason: string, maker: string, asked_at: string|null, mine: bool}
 */
final readonly class ApprovalInbox
{
    public const int LIMIT = 200;

    /**
     * @return array{to_decide: list<Row>, waiting_on_others: list<Row>}
     */
    public function for(Membership $official): array
    {
        $approvals = Approval::query()
            ->with(['maker.user:id,name', 'subject'])
            ->where('status', ApprovalStatus::Pending)
            ->oldest()
            ->oldest('id')
            ->limit(self::LIMIT)
            ->get();

        $toDecide = [];
        $waiting = [];

        foreach ($approvals as $approval) {
            $row = $this->row($approval, $official);

            if ($row['mine']) {
                $waiting[] = $row;
            } else {
                $toDecide[] = $row;
            }
        }

        return ['to_decide' => $toDecide, 'waiting_on_others' => $waiting];
    }

    /**
     * @return Row
     */
    private function row(Approval $approval, Membership $official): array
    {
        [$member, $amount, $issue] = $this->about($approval);

        return [
            'id' => $approval->id,
            'action' => $approval->action->value,
            'member' => $member,
            'amount' => $amount,
            'issue' => $issue,
            'reason' => $approval->reason,
            'maker' => $approval->maker->user->name,
            'asked_at' => $approval->created_at?->toIso8601String(),
            'mine' => $approval->maker_id === $official->getKey(),
        ];
    }

    /**
     * Who and how much the request is about, from its subject.
     *
     * @return array{string|null, Money|null, string|null}
     */
    private function about(Approval $approval): array
    {
        $subject = $approval->subject;

        return match (true) {
            // A write-off is about the principal still owed; an approval, the principal asked for.
            $subject instanceof Loan => [$subject->member->user->name, $approval->action === ApprovalAction::LoanWriteOff ? $subject->loadMissing('installments')->principalOutstanding() : $subject->principal_minor, null],
            $subject instanceof Fine => [$subject->member->user->name, $subject->amount_minor->minus($subject->paid_minor), null],
            $subject instanceof MgrSlot => [$subject->member->user->name, $subject->amount_minor, null],
            $subject instanceof ReconciliationIssue => [null, null, $subject->type->value],
            default => [null, null, null],
        };
    }
}
