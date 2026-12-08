<?php

declare(strict_types=1);

use App\Domain\Notifications\Messages\FineCharged;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// The inbox and Settings > Notifications on the web (SPEC §11).

beforeEach(function (): void {
    $this->user = User::factory()->create(['phone' => '+254700000002']);
    $this->user->notify(new FineCharged('01je6q4m2z0000000000000001', 'Umoja', 'KES 100.00', 'Late'));
});

it('shows the inbox and the unread count on every page, and marks all read', function (): void {
    $this->actingAs($this->user)->get(route('notifications.index'))->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('notifications')
            ->where('unreadNotifications', 1)
            ->where('notifications.0.title', 'Fine of KES 100.00'));

    $this->put(route('notifications.update'))->assertRedirect(route('notifications.index'));
    expect($this->user->unreadNotifications()->count())->toBe(0);
});

it('saves the ticked boxes and turns off the rest', function (): void {
    $this->actingAs($this->user)->get(route('notification-preferences.edit'))->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/notifications')
            ->where('reachable', ['mail' => true, 'sms' => true, 'push' => false]));

    $this->put(route('notification-preferences.update'), ['preferences' => ['payment_confirmed' => ['sms' => '1']]])
        ->assertRedirect(route('notification-preferences.edit'));

    // A JSON column may reorder keys, so compare without order.
    expect($this->user->refresh()->notification_preferences)->toEqual([
        'payment_confirmed' => ['push' => false],
        'contribution_reminder' => ['push' => false, 'sms' => false],
        'approval_needed' => ['push' => false, 'mail' => false],
        'fine_charged' => ['push' => false],
        'meeting_scheduled' => ['push' => false, 'sms' => false],
        'guarantee_called' => ['push' => false, 'sms' => false],
        'monthly_note' => ['push' => false],
    ]);
});
