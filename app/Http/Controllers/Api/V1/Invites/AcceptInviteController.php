<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Invites;

use App\Domain\Groups\Actions\RespondToInvite;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MyMembershipResource;
use App\Models\User;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * POST /api/v1/invites/{invite}/accept: the invited person joins the group. {invite} is the membership id that
 * GET me lists with status "invited". Someone else's invite, or one already answered, is a 404.
 */
#[Group('Invites')]
final class AcceptInviteController extends Controller
{
    #[Endpoint('Accept an invite', 'Joins the group: the membership becomes active from today. `invite` is a membership id that `GET me` lists with status `invited`. Someone else\'s invite, or one already answered, is a 404.')]
    #[ResponseFromFile('docs/api/responses/invites.accept.json')]
    #[ResponseFromFile('docs/api/responses/errors.not-found.json', 404, description: 'Not your pending invite')]
    public function __invoke(Request $request, string $invite, RespondToInvite $respond): MyMembershipResource
    {
        /** @var User $user */
        $user = $request->user();

        return new MyMembershipResource($respond->accept($user, $invite));
    }
}
