<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Realtime;

use App\Domain\Realtime\RealtimeSettings;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * GET /api/v1/realtime: where the app connects for live updates (SPEC §15).
 */
#[Group('Live updates')]
final class RealtimeController extends Controller
{
    #[Endpoint('Live update settings', <<<'MD'
        Where to open the WebSocket (Laravel Reverb, Pusher protocol 7) and which channels to join. With `enabled: false` the
        app keeps polling. Join `private-user.{id}` for your inbox and your M-Pesa prompts, and `private-group.{id}` for each
        group you are active in; sign each join with `POST broadcasting/auth`.

        Events are signals: fetch the details through the API.
        - On `private-user.{id}`: `PaymentConfirmed` `{payment_id, group_id, status, amount_minor, receipt}`,
          `PaymentFailed` `{payment_id, group_id, status, reason}`, and
          `Illuminate\Notifications\Events\BroadcastNotificationCreated` (a new inbox message, the same fields as
          `me/notifications`).
        - On `private-group.{id}`: `MeetingUpdated` `{meeting_id, status, counts}` and `ContributionRecorded`
          `{contribution_id, schedule_id, received_on}`.
        MD)]
    #[Response(['data' => [
        'enabled' => true,
        'broadcaster' => 'reverb',
        'key' => 'chama-reverb-key',
        'host' => 'chama.example',
        'port' => 443,
        'scheme' => 'https',
        'auth_endpoint' => 'https://chama.example/api/v1/broadcasting/auth',
        'user_channel' => 'private-user.7',
    ]], description: 'Live updates on')]
    #[Response(['data' => ['enabled' => false]], description: 'Live updates off: poll instead')]
    #[ResponseFromFile('docs/api/responses/errors.unauthenticated.json', 401, description: 'No token, or an expired one')]
    public function __invoke(Request $request, RealtimeSettings $settings): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $client = $settings->forClients();

        if ($client === null) {
            return response()->json(['data' => ['enabled' => false]]);
        }

        return response()->json(['data' => [
            'enabled' => true,
            ...$client,
            'auth_endpoint' => route('api.v1.broadcasting.auth'),
            'user_channel' => "private-user.{$user->getKey()}",
        ]]);
    }
}
