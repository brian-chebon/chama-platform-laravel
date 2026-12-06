<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Demo\DemoMode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * PUT /api/v1/me/locale: the app tells the platform which language the person picked (SPEC §16), the API twin of the
 * web's language switch. Texts, emails, statements and the API's own messages then use it. The shared demo logins keep
 * theirs, as on the web, so one visitor can't change the language for everyone after them.
 */
#[Group('You and your groups')]
final class MyLocaleController extends Controller
{
    #[Endpoint('Set my language', 'Saves `en` or `sw` as your language and answers with your account. Texts, emails, statements and the messages in this API follow it from the next request.')]
    #[BodyParam('locale', 'string', 'en or sw.', example: 'sw')]
    #[ResponseFromFile('docs/api/responses/me.locale.json', 200)]
    #[ResponseFromFile('docs/api/responses/errors.validation.json', 422, description: 'Not en or sw')]
    public function __invoke(Request $request, DemoMode $demo): UserResource
    {
        $validated = $request->validate(['locale' => ['required', Rule::in(SetLocale::SUPPORTED)]]);

        /** @var User $user */
        $user = $request->user();

        if (! $demo->isDemoLogin($user)) {
            $user->forceFill(['locale' => (string) $validated['locale']])->save();
        }

        return new UserResource($user);
    }
}
