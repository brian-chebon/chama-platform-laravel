<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Loans;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Loans\Actions\ApplyForLoan;
use App\Domain\Loans\Actions\MarkLoanDefaulted;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\LoanEligibility;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Shared\DomainRuleViolation;
use App\Domain\Shared\Money;
use App\Http\Controllers\Api\V1\Loans\LoanController as ApiLoanController;
use App\Http\Requests\Web\LoanFormRequest;
use App\Http\Resources\V1\LoanProductResource;
use App\Http\Resources\V1\LoanResource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The loans pages (SPEC §7, §16): the list with the products and the application form, and one loan with whatever the
 * person may do next.
 */
final class LoanController extends LoanStepController
{
    public function index(Request $request, LoanEligibility $eligibility): Response
    {
        Gate::authorize('viewAny', Loan::class);
        $me = $this->currentGroup->membership();
        $status = LoanStatus::tryFrom($request->string('status')->toString());
        $free = $eligibility->freeSavings($me);
        $owed = $eligibility->owedOnOpenLoans($me);

        $loans = Loan::query()
            ->with(['product', 'member.user', 'guarantors.guarantor.user'])
            ->unless($me->isOfficial(), fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('member_id', $me->getKey())
                ->orWhereHas('guarantors', fn (Builder $g) => $g->where('guarantor_id', $me->getKey()))))
            ->when($status, fn (Builder $q, LoanStatus $s) => $q->where('status', $s))
            ->latest()
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $products = LoanProduct::query()->orderByDesc('active')->orderBy('name')->get();

        return Inertia::render('groups/loans', [
            'loans' => LoanResource::collection($loans)->resolve(),
            'status' => $status?->value,
            'statuses' => array_map(fn (LoanStatus $s): string => $s->value, LoanStatus::cases()),
            'products' => $products->map(fn (LoanProduct $p): array => [
                ...new LoanProductResource($p)->resolve(),
                'my_limit' => $p->limitFor($free)->minus($owed)->isNegative() ? null : $p->limitFor($free)->minus($owed),
            ])->values(),
            'members' => Membership::query()->with('user')->where('status', MembershipStatus::Active)->orderBy('member_no')->get()
                ->map(fn (Membership $m): array => ['id' => $m->id, 'member_no' => $m->member_no, 'name' => $m->user->name])->values(),
            'me' => $me->id,
            'freeSavings' => $free,
            'waitingForMe' => $this->waitingFor($me->id, $me->isOfficial()),
            'canApply' => Gate::allows('create', Loan::class),
            'canApplyForOthers' => Gate::allows('applyForOthers', Loan::class),
            'canManageProducts' => Gate::allows('create', LoanProduct::class),
        ]);
    }

    public function store(LoanFormRequest $request, ApplyForLoan $apply): RedirectResponse
    {
        $me = $this->currentGroup->membership();
        $borrower = $request->filled('member_id')
            ? Membership::query()->find($request->string('member_id')->toString()) ?? throw ValidationException::withMessages(['member_id' => __('Choose a member of this group.')])
            : $me;
        Gate::authorize($borrower->is($me) ? 'create' : 'applyForOthers', Loan::class);

        $product = LoanProduct::query()->find($request->string('product_id')->toString())
            ?? throw ValidationException::withMessages(['product_id' => __('No such loan product in this group.')]);

        $guarantors = [];

        foreach ((array) $request->input('guarantors', []) as $i => $pledge) {
            if (! is_array($pledge) || ($pledge['member_id'] ?? null) === null || $pledge['member_id'] === '') {
                continue;
            }

            $guarantors[] = [
                'member' => Membership::query()->find((string) $pledge['member_id']) ?? throw ValidationException::withMessages(["guarantors.{$i}.member_id" => __('Choose a member of this group.')]),
                'amount' => $request->money("guarantors.{$i}.amount"),
            ];
        }

        try {
            $loan = $apply->handle($product, $borrower, $request->money(), $guarantors, $request->input('purpose'), $me);
        } catch (DomainRuleViolation $e) {
            throw ValidationException::withMessages(['loan' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $guarantors === []
            ? __('Saved as a draft. Submit it when it is ready.')
            : __('Saved as a draft. Your guarantors have been asked.')]);

        return to_route('groups.loans.show', ['group' => $this->currentGroup->get()->id, 'loan' => $loan->id]);
    }

    public function show(Loan $loan, LoanEligibility $eligibility): Response
    {
        abort_unless(Gate::allows('view', $loan), 404);
        $me = $this->currentGroup->membership();
        $loan->load(ApiLoanController::DETAIL);
        $pending = $loan->approvals->first(fn (Approval $a): bool => $a->isPending() && $a->action === ApprovalAction::LoanApproval);
        $writeOff = $loan->approvals->first(fn (Approval $a): bool => $a->isPending() && $a->action === ApprovalAction::LoanWriteOff);
        $today = CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();
        $isBorrower = $loan->member_id === $me->id;
        $myPledge = $loan->guarantors->firstWhere('guarantor_id', $me->id);
        $officialNotBorrower = ! $isBorrower && Gate::allows('decide', $loan);
        $daysLate = $loan->isStatus(LoanStatus::Active, LoanStatus::Defaulted) ? $loan->daysLate($today) : 0;

        return Inertia::render('groups/loan', [
            'loan' => new LoanResource($loan)->resolve(),
            'today' => $today->toDateString(),
            // What stands in the way now, for drafts and loans waiting for a decision.
            'problems' => $loan->isStatus(LoanStatus::Draft, LoanStatus::Submitted) ? $eligibility->problems($loan, $today) : [],
            'days_late' => $daysLate,
            // A write-off waiting for a second official: who asked, why, and whether the guarantors pay first.
            'write_off' => $writeOff === null ? null : [
                'maker' => $writeOff->maker->user->name,
                'reason' => $writeOff->reason,
                'from_guarantors' => ($writeOff->details['from_guarantors'] ?? 'no') === 'yes',
            ],
            // How a written-off loan was closed: taken from the guarantors, and lost.
            'written_off' => $loan->status === LoanStatus::WrittenOff ? [
                'on' => $loan->written_off_on?->toDateString(),
                'recovered' => $loan->recovered_minor ?? Money::zero(),
                'lost' => $loan->written_off_minor ?? Money::zero(),
            ] : null,
            'can' => [
                'answer' => $loan->status === LoanStatus::Draft && $myPledge !== null && $myPledge->status->value === 'pending',
                'submit' => $loan->status === LoanStatus::Draft && Gate::allows('update', $loan),
                'cancel' => $loan->status->isCancellable() && Gate::allows('update', $loan),
                'recommend' => $loan->status === LoanStatus::Submitted && $pending === null && ! $isBorrower && Gate::allows('decide', $loan),
                'decide' => $loan->status === LoanStatus::Submitted && $pending !== null && $pending->maker_id !== $me->id && ! $isBorrower && Gate::allows('decide', $loan),
                'disburse' => $loan->status === LoanStatus::Approved && Gate::allows('handleMoney', $loan),
                'repay' => $loan->isStatus(LoanStatus::Active, LoanStatus::Defaulted) && Gate::allows('handleMoney', $loan),
                'mark_defaulted' => $loan->status === LoanStatus::Active && $daysLate >= MarkLoanDefaulted::AFTER_DAYS && $officialNotBorrower,
                'request_write_off' => $loan->status === LoanStatus::Defaulted && $writeOff === null && $officialNotBorrower,
                'decide_write_off' => $loan->status === LoanStatus::Defaulted && $writeOff !== null && $writeOff->maker_id !== $me->id && $officialNotBorrower,
            ],
        ]);
    }

    /**
     * How many loans wait on this person: guarantor answers for everyone, decisions for officials.
     */
    private function waitingFor(string $me, bool $official): int
    {
        $answers = Loan::query()->where('status', LoanStatus::Draft)
            ->whereHas('guarantors', fn (Builder $g) => $g->where('guarantor_id', $me)->where('status', 'pending'))
            ->count();

        return $answers + ($official ? Loan::query()->where('status', LoanStatus::Submitted)->where('member_id', '!=', $me)->count() : 0);
    }
}
