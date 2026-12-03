<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Actions\RequestEmailChange;
use App\Domain\Identity\Exceptions\TooManyEmailChanges;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateMyEmailRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * PUT /api/v1/me/email: a person adds or changes their own email (SPEC §12, §13). Members an official added by phone
 * have none, and this is how they get one, and with it a way into the web app.
 */
#[Group('You and your groups')]
final class MyEmailController extends Controller
{
    #[Endpoint('Add or change my email', 'Sends a confirmation link to the address and answers 202 with the address in `pending_email`. It becomes your `email` only when you open the link, which works for 60 minutes; asking again replaces the pending address and its link. If you have no password yet, the link then lets you choose one for the web app. Five requests an hour, shared with the web profile page; past that, 429 with Retry-After.')]
    #[ResponseFromFile('docs/api/responses/me.email.json', 202)]
    #[ResponseFromFile('docs/api/responses/errors.validation.json', 422, description: 'Not an email address, or already your confirmed email (`domain_rule`)')]
    public function __invoke(UpdateMyEmailRequest $request, RequestEmailChange $change): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $change->handle($user, $request->email());
        } catch (TooManyEmailChanges $e) {
            throw new ThrottleRequestsException(
                __($e->getMessage(), ['minutes' => $e->minutes()]),
                headers: ['Retry-After' => $e->retryAfterSeconds],
            );
        }

        return new UserResource($user)->response()->setStatusCode(202);
    }
}
