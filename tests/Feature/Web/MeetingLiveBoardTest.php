<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Meetings\Actions\CloseMeeting;
use App\Domain\Meetings\Actions\MarkAttendance;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithPayments;

// Live mode (SPEC §9, §15): on the meeting day, while it is open, everyone sees the marks and the day's money add up.

uses(InteractsWithPayments::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    Bus::fake();
    $schedule = fn (string $at): Meeting => $this->inGroup(fn (): Meeting => resolve(ScheduleMeeting::class)
        ->handle($this->treasurer, 'Meeting', CarbonImmutable::parse($at, 'Africa/Nairobi')));
    $this->today = $schedule('2026-04-10 08:00');
    $this->lastWeek = $schedule('2026-04-03 08:00');
    $this->inGroup(function (): void {
        $record = resolve(RecordContribution::class);
        $record->handle($this->member, $this->schedule, Money::parse('1000'), PaymentMethod::Cash, CarbonImmutable::parse('2026-04-10', 'Africa/Nairobi'), $this->treasurer);
        $record->handle($this->other, $this->schedule, Money::parse('500'), PaymentMethod::Cash, CarbonImmutable::parse('2026-04-10', 'Africa/Nairobi'), $this->treasurer);
        $record->handle($this->other, $this->schedule, Money::parse('700'), PaymentMethod::Cash, CarbonImmutable::parse('2026-04-09', 'Africa/Nairobi'), $this->treasurer);
        resolve(MarkAttendance::class)->handle($this->today, $this->member, AttendanceStatus::Present, $this->treasurer);
    });
});

it('shows a member the live board on the day: marks, and the money counted today', function (): void {
    $this->actingAs($this->member->user)
        ->get(route('groups.meetings.show', [$this->group->id, $this->today->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('meeting.counts.present', 1)
            ->where('meeting.live.day', '2026-04-10')
            ->where('meeting.live.members', 3)
            ->where('meeting.live.collected.minor', 150_000)
            ->where('meeting.live.payments', 2));
});

it('has no live board on another day, or once the meeting is closed', function (): void {
    $this->actingAs($this->member->user)
        ->get(route('groups.meetings.show', [$this->group->id, $this->lastWeek->id]))
        ->assertInertia(fn (Assert $page): Assert => $page->where('meeting.live', null));

    $this->inGroup(fn () => resolve(CloseMeeting::class)->handle($this->today, $this->treasurer));

    $this->actingAs($this->member->user)
        ->get(route('groups.meetings.show', [$this->group->id, $this->today->id]))
        ->assertInertia(fn (Assert $page): Assert => $page->where('meeting.live', null));
});

it('gives the app the same board on the meeting, by API', function (): void {
    Sanctum::actingAs($this->member->user);

    $this->getJson("/api/v1/groups/{$this->group->id}/meetings/{$this->today->id}")->assertOk()
        ->assertJsonPath('data.live.day', '2026-04-10')
        ->assertJsonPath('data.live.members', 3)
        ->assertJsonPath('data.live.collected.minor', 150_000)
        ->assertJsonPath('data.live.collected.formatted', 'KES 1,500.00')
        ->assertJsonPath('data.live.payments', 2);
    $this->getJson("/api/v1/groups/{$this->group->id}/meetings/{$this->lastWeek->id}")->assertOk()
        ->assertJsonPath('data.live', null);
});
