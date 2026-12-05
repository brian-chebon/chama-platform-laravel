<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sync;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Sync\SyncFeed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SyncPullRequest;
use App\Http\Resources\V1\ContributionResource;
use App\Http\Resources\V1\ContributionScheduleResource;
use App\Http\Resources\V1\MeetingResource;
use App\Http\Resources\V1\MemberResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use LogicException;

/**
 * GET /api/v1/groups/{group}/sync/pull?cursor=: what changed since the app's last pull (SPEC §14).
 */
#[Group('Offline sync')]
final class SyncPullController extends Controller
{
    #[Endpoint('Pull changes', 'Members, contribution schedules, contributions and meetings that changed after `cursor`, each once with its current state, plus tombstones for deleted ones. Keep calling with `next_cursor` while `has_more` is true. Leave `cursor` out for a first, full copy. Ordinary members get only their own contributions; the same rules as the other endpoints apply to every field. A cursor older than the pruned log (90 days of tombstones) is a 410 `sync_reset_required`: drop the local copy and pull from the start.')]
    #[ResponseFromFile('docs/api/responses/sync.pull.json')]
    public function __invoke(SyncPullRequest $request, SyncFeed $feed, CurrentGroup $currentGroup): JsonResponse
    {
        $actor = $currentGroup->membership();
        $page = $feed->page($request->cursor(), $request->limit());
        $changes = [];
        $tombstones = [];

        foreach ($page['entries'] as $entry) {
            if ($entry['object'] === null) {
                $tombstones[] = ['model' => $entry['model'], 'id' => $entry['id'], 'deleted_at' => $entry['deleted_at']];

                continue;
            }

            if (! $this->visibleTo($actor, $entry['object'])) {
                continue;
            }

            $changes[] = ['model' => $entry['model'], 'id' => $entry['id'], 'data' => $this->resource($entry['object'])->resolve($request)];
        }

        return response()->json([
            'changes' => $changes,
            'tombstones' => $tombstones,
            'next_cursor' => (string) $page['next_cursor'],
            'has_more' => $page['has_more'],
        ]);
    }

    /**
     * Ordinary members see only their own contributions, as on GET contributions.
     */
    private function visibleTo(Membership $actor, Model $object): bool
    {
        return ! $object instanceof Contribution || $actor->isOfficial() || $object->member_id === $actor->id;
    }

    private function resource(Model $object): JsonResource
    {
        return match (true) {
            $object instanceof Membership => new MemberResource($object),
            $object instanceof Contribution => new ContributionResource($object),
            $object instanceof ContributionSchedule => new ContributionScheduleResource($object),
            $object instanceof Meeting => new MeetingResource($object),
            default => throw new LogicException('No API resource for '.$object::class.'.'),
        };
    }
}
