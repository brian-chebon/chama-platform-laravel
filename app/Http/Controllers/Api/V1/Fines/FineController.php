<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fines;

use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\FineIndexRequest;
use App\Http\Resources\V1\FineResource;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Fines')]
final class FineController extends Controller
{
    /** What FineResource reads. */
    public const array DETAIL = ['member.user', 'rule', 'payments'];

    #[Endpoint('List fines', 'Newest first. Members see their own; officials see everyone\'s, can filter by member, and see a waiver waiting for a second official under `waiver`.')]
    #[ResponseFromFile('docs/api/responses/fines.index.json')]
    public function index(FineIndexRequest $request, CurrentGroup $currentGroup): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Fine::class);
        $me = $currentGroup->membership();
        $member = Gate::allows('viewAll', Fine::class) ? $request->member() : $me->getKey();

        /** @var CursorPaginator<int, Fine> $fines */
        $fines = Fine::query()
            ->with(self::DETAIL)
            ->when($member !== null, fn ($q) => $q->where('member_id', $member))
            ->when($request->status(), fn ($q, FineStatus $status) => $q->where('status', $status))
            ->latest('charged_on')
            ->orderByDesc('id')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return FineResource::withWaivers(FineResource::collection($fines));
    }

    #[Endpoint('Charge a fine', 'Officials only: a custom fine, with what it is for. Rule-based fines are charged by the scheduler and by closing meetings.')]
    #[BodyParam('member_id', 'string', 'A membership ID.', example: '01je6q4m2z0000000000000002')]
    #[BodyParam('amount_minor', 'integer', 'Integer cents.', example: 50000)]
    #[BodyParam('reason', 'string', 'What it is for, for the member.', example: 'Left the meeting early without permission')]
    #[BodyParam('charged_on', 'string', 'Y-m-d, today or earlier. Defaults to today.', required: false, example: 'No-example')]
    #[ResponseFromFile('docs/api/responses/fines.store.json', 201)]
    public function store(Request $request, CurrentGroup $currentGroup, ChargeFine $charge): JsonResponse
    {
        Gate::authorize('create', Fine::class);
        $data = $request->validate([
            'member_id' => ['required', 'string', 'size:26'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:100000000'],
            'reason' => ['required', 'string', 'max:255'],
            'charged_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $member = Membership::query()->find((string) $data['member_id']) ?? throw ValidationException::withMessages(['member_id' => __('Choose a member of this group.')]);
        $timezone = $currentGroup->get()->timezone;

        $fine = $charge->handle(
            $member,
            Money::ofMinor((int) $data['amount_minor']),
            (string) $data['reason'],
            isset($data['charged_on']) ? CarbonImmutable::parse($data['charged_on'], $timezone) : CarbonImmutable::now($timezone)->startOfDay(),
            $currentGroup->membership(),
        );

        return new FineResource($fine->load(self::DETAIL))->response()->setStatusCode(201);
    }
}
