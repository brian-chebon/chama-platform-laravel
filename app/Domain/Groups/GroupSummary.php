<?php

declare(strict_types=1);

namespace App\Domain\Groups;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\ContributionArrears;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * The group home screen, for the acting member of the current group: their balances, where they stand on each active
 * contribution schedule and when the next payment is due, and, for officials, the group's totals and the requests
 * waiting for them as second official. The API (GET groups/{g}) and the web home page show the same numbers.
 */
final readonly class GroupSummary
{
    public function __construct(
        private CurrentGroup $currentGroup,
        private LedgerService $ledger,
        private ContributionArrears $arrears,
    ) {}

    /**
     * @return array{
     *     my_balances: array{savings: Money, loans: Money, fines: Money, merry_go_round: Money},
     *     my_contributions: list<array{schedule: array{id: string, name: string}, member_id: string, expected: Money, paid: Money, arrears: Money, advance: Money, next_due: array{on: string, amount: Money}|null}>,
     *     totals: array<string, Money|int>|null,
     *     approvals_waiting: array{total: int, by_action: array<string, int>}|null,
     * }
     */
    public function forActingMember(): array
    {
        $group = $this->currentGroup->get();
        $me = $this->currentGroup->membership();
        $today = CarbonImmutable::now($group->timezone)->startOfDay();

        $contributions = [];

        foreach (ContributionSchedule::query()->with('overrides')->where('active', true)->orderBy('name')->get() as $schedule) {
            $next = GeneratePeriods::nextDueDate($schedule, $today);
            $contributions[] = [
                'schedule' => ['id' => $schedule->id, 'name' => $schedule->name],
                ...$this->arrears->forMember($schedule, $me, $today)->toArray(),
                'next_due' => $next instanceof CarbonImmutable ? ['on' => $next->toDateString(), 'amount' => $schedule->amountFor($me)] : null,
            ];
        }

        return [
            'my_balances' => [
                'savings' => $this->ledger->balance(AccountCode::MemberSavings, $me),
                'loans' => $this->ledger->balance(AccountCode::LoansReceivable, $me),
                'fines' => $this->ledger->balance(AccountCode::FinesReceivable, $me),
                'merry_go_round' => $this->ledger->balance(AccountCode::MerryGoRoundPot, $me),
            ],
            'my_contributions' => $contributions,
            'totals' => $me->isOfficial() ? $this->totals() : null,
            'approvals_waiting' => $me->isOfficial() ? $this->approvalsWaitingFor($me) : null,
        ];
    }

    /**
     * Requests another official made that this one may decide (SPEC §1: the maker never checks their own), by kind.
     *
     * @return array{total: int, by_action: array<string, int>}
     */
    private function approvalsWaitingFor(Membership $me): array
    {
        $byAction = Approval::query()
            ->where('status', ApprovalStatus::Pending)
            ->where('maker_id', '!=', $me->getKey())
            ->toBase()
            ->selectRaw('action, count(*) as waiting')
            ->groupBy('action')
            ->orderBy('action')
            ->pluck('waiting', 'action')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        return ['total' => array_sum($byAction), 'by_action' => $byAction];
    }

    /**
     * @return array<string, Money|int>
     */
    private function totals(): array
    {
        return [
            'active_members' => Membership::query()->active()->count(),
            'cash_at_hand' => $this->ledger->balance(AccountCode::CashWithTreasurer),
            'mpesa' => $this->ledger->balance(AccountCode::MpesaPaybill),
            'savings' => $this->ledger->balance(AccountCode::MemberSavings),
            'loans_outstanding' => $this->ledger->balance(AccountCode::LoansReceivable),
            'welfare_fund' => $this->ledger->balance(AccountCode::WelfareFund),
            'unallocated_receipts' => $this->ledger->balance(AccountCode::UnallocatedReceipts),
        ];
    }
}
