<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;

#[Group('Notifications')]
final class NotificationReadController extends Controller
{
    #[Endpoint('Mark messages read', 'The ones named in `ids`, or every one when `ids` is left out. Answers how many are still unread.')]
    #[BodyParam('ids', 'string[]', 'Message IDs.', required: false, example: ['9f2c1f6e-1b1f-4a8e-9d1f-2a3b4c5d6e7f'])]
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $ids = $request->validate(['ids' => ['sometimes', 'array', 'max:100'], 'ids.*' => ['string', 'max:36']])['ids'] ?? null;

        $user->unreadNotifications()
            ->when(is_array($ids), fn ($q) => $q->whereIn('id', $ids))
            ->update(['read_at' => now()]);

        return response()->json(['data' => ['unread' => $user->unreadNotifications()->count()]]);
    }
}
