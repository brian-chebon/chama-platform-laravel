<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loans;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Actions\ApplyForLoan;
use App\Domain\Loans\Models\Loan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoanIndexRequest;
use App\Http\Requests\Api\V1\StoreLoanRequest;
use App\Http\Resources\V1\LoanResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Loans')]
final class LoanController extends Controller
{
    /**
     * The detail view's relations.
     */
    public const array DETAIL = ['product', 'member.user', 'guarantors.guarantor.user', 'installments', 'repayments', 'approvals.maker.user', 'approvals.checker.user'];

    #[Endpoint('List loans', 'Newest first. Officials see every loan and can filter by member; others see the loans they borrowed or were asked to guarantee.')]
    #[ResponseFromFile('docs/api/responses/loans.index.json')]
    public function index(LoanIndexRequest $request, CurrentGroup $currentGroup): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Loan::class);
        $me = $currentGroup->membership();

        $loans = Loan::query()
            ->with(['product', 'member.user', 'guarantors.guarantor.user'])
            ->unless($me->isOfficial(), fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('member_id', $me->getKey())
                ->orWhereHas('guarantors', fn (Builder $g) => $g->where('guarantor_id', $me->getKey()))))
            ->when($me->isOfficial() ? $request->validated('member') : null, fn (Builder $q, string $member) => $q->where('member_id', $member))
            ->when($request->validated('status'), fn (Builder $q, string $status) => $q->where('status', $status))
            ->latest()
            ->orderByDesc('id')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return LoanResource::collection($loans);
    }

    #[Endpoint('Apply for a loan', 'Starts a draft and asks the guarantors you name; each answers with `POST loans/{loan}/guarantee`. Officials may apply for another member with `member_id`. The terms are copied from the product and never change after.')]
    #[ResponseFromFile('docs/api/responses/loans.store.json', 201)]
    public function store(StoreLoanRequest $request, CurrentGroup $currentGroup, ApplyForLoan $apply): JsonResponse
    {
        $me = $currentGroup->membership();
        $borrower = $request->borrower() ?? $me;

        Gate::authorize($borrower->is($me) ? 'create' : 'applyForOthers', Loan::class);

        $loan = $apply->handle($request->product(), $borrower, $request->principal(), $request->guarantors(), $request->input('purpose'), $me);

        return new LoanResource($loan->load(self::DETAIL))->response()->setStatusCode(201);
    }

    #[Endpoint('Show a loan', 'With its schedule, repayments, guarantors and the latest approval. 404 for a loan you may not see.')]
    #[ResponseFromFile('docs/api/responses/loans.show.json')]
    public function show(Loan $loan): LoanResource
    {
        abort_unless(Gate::allows('view', $loan), 404);

        return new LoanResource($loan->load(self::DETAIL));
    }
}
