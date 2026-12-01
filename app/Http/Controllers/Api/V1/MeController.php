<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MyMembershipResource;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * GET /api/v1/me: the signed-in person and the groups they can switch between.
 */
#[Group('You and your groups')]
final class MeController extends Controller
{
    #[Endpoint('Who am I', 'The signed-in person and the groups they can switch between, including invites waiting for an answer (`status: invited`).')]
    #[ResponseFromFile('docs/api/responses/me.json')]
    #[ResponseFromFile('docs/api/responses/errors.unauthenticated.json', 401, description: 'No token, or an expired one')]
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $memberships = $user->memberships()
            ->with('group')
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::Invited])->oldest()
            ->get();

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'memberships' => MyMembershipResource::collection($memberships),
            ],
        ]);
    }
}
