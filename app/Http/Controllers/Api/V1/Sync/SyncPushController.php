<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sync;

use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Sync\SyncPusher;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SyncPushRequest;
use Illuminate\Http\JsonResponse;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * POST /api/v1/groups/{group}/sync/push: the app's offline writes (SPEC §14).
 */
#[Group('Offline sync')]
final class SyncPushController extends Controller
{
    #[Endpoint('Push offline writes', 'Applies up to 50 mutations, oldest `recorded_at` first, and answers one result per mutation in the order sent: `applied`, `duplicate` (the key was seen before and applied) or `rejected` with a `code` and a `message` for the treasurer. A repeated key gets its first result back; a repeated key with a different type or payload is rejected as `idempotency_conflict` and nothing is applied. Rejection codes: `forbidden`, `idempotency_conflict`, `invalid_payload`, `not_found`, `domain_rule`, `unknown_type`, `unsupported_type`. A malformed batch is a 422 for the whole request.')]
    #[ResponseFromFile('docs/api/responses/sync.push.json')]
    #[ResponseFromFile('docs/api/responses/errors.validation.json', 422, description: 'Malformed batch')]
    public function __invoke(SyncPushRequest $request, SyncPusher $pusher, CurrentGroup $currentGroup): JsonResponse
    {
        return response()->json([
            'results' => $pusher->push($currentGroup->membership(), $request->mutations()),
        ]);
    }
}
