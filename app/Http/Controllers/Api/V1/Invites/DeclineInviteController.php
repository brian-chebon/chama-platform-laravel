<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Invites;

use App\Domain\Groups\Actions\RespondToInvite;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /api/v1/invites/{invite}/decline: the invited person says no. The membership is kept as "exited", so the
 * member number is never reused, and an official can invite them again later.
 */
final class DeclineInviteController extends Controller
{
    public function __invoke(Request $request, string $invite, RespondToInvite $respond): Response
    {
        /** @var User $user */
        $user = $request->user();

        $respond->decline($user, $invite);

        return response()->noContent();
    }
}
