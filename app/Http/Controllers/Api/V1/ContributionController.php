<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ContributionIndexRequest;
use App\Http\Resources\V1\ContributionResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Contributions')]
final class ContributionController extends Controller
{
    /**
     * GET /api/v1/groups/{group}/contributions: newest first, cursor-paginated.
     *
     * Officials see everyone's and can filter by member; members see only their own.
     */
    #[Endpoint('List contributions', 'Newest first. Officials see everyone\'s and can filter by member; ordinary members see only their own.')]
    #[QueryParam('cursor', 'string', 'Where to continue: `meta.next_cursor` from the previous page.', required: false, example: 'No-example')]
    #[ResponseFromFile('docs/api/responses/contributions.index.json')]
    public function index(ContributionIndexRequest $request, CurrentGroup $currentGroup): AnonymousResourceCollection
    {
        $me = $currentGroup->membership();
        $member = $me->isOfficial() ? $request->validated('member') : $me->getKey();

        $contributions = Contribution::query()
            ->with(['schedule', 'member.user'])
            ->when($member !== null, fn ($q) => $q->where('member_id', $member))
            ->when($request->validated('schedule'), fn ($q, $schedule) => $q->where('schedule_id', $schedule))
            ->when($request->validated('status') === 'counted', fn ($q) => $q->whereNull('voided_at'))
            ->when($request->validated('status') === 'voided', fn ($q) => $q->whereNotNull('voided_at'))
            ->latest('received_on')
            ->orderByDesc('id')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return ContributionResource::collection($contributions);
    }
}
