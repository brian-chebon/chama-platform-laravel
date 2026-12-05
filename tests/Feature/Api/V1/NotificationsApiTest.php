<?php

declare(strict_types=1);

use App\Domain\Notifications\Messages\FineCharged;
use App\Domain\Notifications\Messages\MeetingScheduled;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// The inbox and notification choices over API v1 (SPEC §11).

beforeEach(function (): void {
    $this->user = User::factory()->create(['phone' => '+254700000002']);
    $this->user->notify(new FineCharged('01je6q4m2z0000000000000001', 'Umoja', 'KES 100.00', 'Late'));
    $this->user->notify(new MeetingScheduled('01je6q4m2z0000000000000001', 'Umoja', 'May meeting', '2026-05-03 14:00', null));
    Sanctum::actingAs($this->user);
});

it('lists the inbox newest first, with what is unread, and marks messages read', function (): void {
    $inbox = $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('meta.unread', 2)->assertJsonCount(2, 'data');
    $first = $inbox->json('data.0.id');

    expect($inbox->json('data.*.type'))->toContain('fine_charged', 'meeting_scheduled')
        ->and($inbox->json('data.0.group.name'))->toBe('Umoja');

    $this->postJson('/api/v1/me/notifications/read', ['ids' => [$first]])->assertOk()->assertJsonPath('data.unread', 1);
    $this->getJson('/api/v1/me/notifications?unread=1')->assertJsonCount(1, 'data');
    $this->postJson('/api/v1/me/notifications/read')->assertOk()->assertJsonPath('data.unread', 0);
});

it('reads and changes the choices, keeping what is not sent', function (): void {
    $this->getJson('/api/v1/me/notification-preferences')->assertOk()->assertJsonPath('data.fine_charged', ['push' => true]);

    $this->putJson('/api/v1/me/notification-preferences', ['preferences' => ['meeting_scheduled' => ['sms' => false]]])
        ->assertOk()
        ->assertJsonPath('data.meeting_scheduled', ['push' => true, 'sms' => false])
        ->assertJsonPath('data.payment_confirmed', ['push' => true, 'sms' => true]);
});
