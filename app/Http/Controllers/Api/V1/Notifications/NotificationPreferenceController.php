<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Domain\Notifications\NotificationPreferences;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * Which channels each kind of message uses for me (SPEC §11). The inbox always gets every message.
 */
#[Group('Notifications')]
final class NotificationPreferenceController extends Controller
{
    #[Endpoint('My notification choices', 'Per kind of message (`payment_confirmed`, `contribution_reminder`, `approval_needed`, `fine_charged`, `meeting_scheduled`), each channel it uses (`push`, `sms`, `mail`) and whether it is on. A channel only reaches you where it can: mail needs a confirmed email, push a signed-in phone app.')]
    #[ResponseFromFile('docs/api/responses/notification-preferences.json')]
    public function show(Request $request, NotificationPreferences $preferences): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $preferences->all($user)]);
    }

    #[Endpoint('Change my notification choices', 'Send only what changes; anything not sent keeps its setting.')]
    #[BodyParam('preferences', 'object', 'Kind of message => channel => on.', example: ['fine_charged' => ['push' => false]])]
    public function update(Request $request, NotificationPreferences $preferences): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, array<string, bool>> $choices */
        $choices = $request->validate(['preferences' => ['required', 'array'], 'preferences.*' => ['array'], 'preferences.*.*' => ['boolean']])['preferences'];
        $preferences->save($user, $choices);

        return response()->json(['data' => $preferences->all($user->refresh())]);
    }
}
