<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Notifications\NotificationPreferences;
use App\Domain\Notifications\NotificationType;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Notifications (SPEC §11): which channels each kind of message uses.
 */
final class NotificationPreferenceController extends Controller
{
    public function edit(Request $request, NotificationPreferences $preferences): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/notifications', [
            'preferences' => $preferences->all($user),
            'reachable' => [
                'mail' => $user->email !== null && $user->email_verified_at !== null,
                'sms' => $user->phone !== null,
                'push' => $user->devices()->whereNotNull('fcm_token')->exists(),
            ],
        ]);
    }

    public function update(Request $request, NotificationPreferences $preferences): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->validate(['preferences' => ['nullable', 'array'], 'preferences.*' => ['array'], 'preferences.*.*' => ['boolean']]);
        // A form sends only the ticked boxes: every channel it doesn't send is off.
        $choices = [];

        foreach (NotificationType::cases() as $type) {
            foreach ($type->defaultChannels() as $channel) {
                $choices[$type->value][$channel->value] = $request->boolean("preferences.{$type->value}.{$channel->value}");
            }
        }

        $preferences->save($user, $choices);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification choices saved.')]);

        return to_route('notification-preferences.edit');
    }
}
