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

/**
 * GET /api/v1/me: the signed-in person and the groups they can switch between.
 */
final class MeController extends Controller
{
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
