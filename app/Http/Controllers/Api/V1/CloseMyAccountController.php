<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\CloseAccount;
use App\Domain\Identity\Exceptions\AccountCannotClose;
use App\Domain\Identity\Otp\OtpBroker;
use App\Domain\Identity\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CloseAccountRequest;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response as DocResponse;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * DELETE /api/v1/me: closes the account from the app (SPEC §24). Members who joined by phone have no password, so a
 * fresh sign-in code texted to their own phone confirms it instead. The refusals come first, so asking while a loan is
 * still owed doesn't use up the code.
 */
#[Group('You and your groups')]
final class CloseMyAccountController extends Controller
{
    #[Endpoint('Close my account', 'Anonymises a group member (their groups keep the records under the member number and "Former member") or deletes someone in no group, then revokes every sign-in. Confirm with a sign-in code just texted to your own phone. Refused with `errors.account` while you owe on a loan or hold an office.')]
    #[DocResponse(status: 204)]
    #[ResponseFromFile('docs/api/responses/errors.validation.json', 422, description: 'A wrong or expired code (`errors.code`), or a reason it can\'t close yet (`errors.account`)')]
    public function __invoke(CloseAccountRequest $request, OtpBroker $otp, CloseAccount $closeAccount): Response
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $closeAccount->ensureCanClose($user);
        } catch (AccountCannotClose $e) {
            throw ValidationException::withMessages(['account' => $e->getMessage()]);
        }

        $confirmed = $user->phone === null ? null : $otp->verify(PhoneNumber::parse($user->phone), $request->code());

        if (! $confirmed instanceof User || ! $confirmed->is($user)) {
            throw ValidationException::withMessages([
                'code' => __('That code is wrong or has expired. Ask for a new one.'),
            ]);
        }

        $closeAccount->handle($user);

        return response()->noContent();
    }
}
