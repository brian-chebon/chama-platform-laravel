<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\NotificationResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Notifications')]
final class NotificationController extends Controller
{
    #[Endpoint('My inbox', 'Every message from every group, newest first, with `meta.unread`. `path` is where the app opens it, inside the message\'s group.')]
    #[QueryParam('unread', 'boolean', 'Only unread messages.', required: false, example: false)]
    #[ResponseFromFile('docs/api/responses/notifications.index.json')]
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $unreadOnly = $request->boolean('unread');

        $notifications = $user->notifications()
            ->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))->latest()
            ->orderByDesc('id')
            ->cursorPaginate(25)
            ->withQueryString();

        return NotificationResource::collection($notifications)->additional(['meta' => ['unread' => $user->unreadNotifications()->count()]]);
    }
}
