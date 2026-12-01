<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Invites;

use App\Domain\Groups\Actions\RespondToInvite;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response as DocResponse;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * POST /api/v1/invites/{invite}/decline: the invited person says no. The membership is kept as "exited", so the
 * member number is never reused, and an official can invite them again later.
 */
#[Group('Invites')]
final class DeclineInviteController extends Controller
{
    #[Endpoint('Decline an invite', 'Says no. The membership is kept as `exited`, so its member number is never reused, and an official can invite the person again later.')]
    #[DocResponse(status: 204, description: 'Declined')]
    #[ResponseFromFile('docs/api/responses/errors.not-found.json', 404, description: 'Not your pending invite')]
    public function __invoke(Request $request, string $invite, RespondToInvite $respond): Response
    {
        /** @var User $user */
        $user = $request->user();

        $respond->decline($user, $invite);

        return response()->noContent();
    }
}
