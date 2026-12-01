<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Invites;

use App\Domain\Groups\Actions\RespondToInvite;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MyMembershipResource;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * POST /api/v1/invites/{invite}/accept: the invited person joins the group. {invite} is the membership id that
 * GET me lists with status "invited". Someone else's invite, or one already answered, is a 404.
 */
final class AcceptInviteController extends Controller
{
    public function __invoke(Request $request, string $invite, RespondToInvite $respond): MyMembershipResource
    {
        /** @var User $user */
        $user = $request->user();

        return new MyMembershipResource($respond->accept($user, $invite));
    }
}
