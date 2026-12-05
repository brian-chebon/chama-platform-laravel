<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Enums\MinutesStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendance;
use App\Domain\Meetings\Models\MeetingMinutes;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;

// The meetings pages (SPEC §9, §16): everyone sees the calendar and the published minutes; officials run the meeting.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);
    [$this->secretary, $this->chair, $this->member, $this->meeting] = ($this->inGroup)(function (): array {
        $official = fn (MembershipRole $role) => Membership::factory()->role($role)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2026-01-01']);
        $secretary = $official(MembershipRole::Secretary);

        return [
            $secretary,
            $official(MembershipRole::Chairperson),
            Membership::factory()->for(User::factory())->create(['joined_at' => '2026-01-01']),
            resolve(ScheduleMeeting::class)->handle($secretary, 'April meeting', CarbonImmutable::parse('2026-04-05 14:00', 'Africa/Nairobi')),
        ];
    });
    resolve(CurrentGroup::class)->forget();
});

function meetingUrl(string $suffix = ''): string
{
    return route('groups.meetings.show', [test()->group->id, test()->meeting->id]).$suffix;
}

it('lists meetings for a member, without the scheduling form', function (): void {
    $this->actingAs($this->member->user)
        ->get(route('groups.meetings.index', $this->group->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('groups/meetings')
            ->has('upcoming', 0)
            ->has('past', 1)
            ->where('past.0.title', 'April meeting')
            ->where('canSchedule', false));
});

it('schedules a meeting from the form, in the group\'s time zone', function (): void {
    $this->actingAs($this->secretary->user)
        ->post(route('groups.meetings.store', $this->group->id), ['title' => 'May meeting', 'scheduled_at' => '2026-05-03T14:00', 'location' => 'Hall'])
        ->assertSessionHasNoErrors();

    $may = ($this->inGroup)(fn (): Meeting => Meeting::query()->where('title', 'May meeting')->sole());
    expect($may->scheduled_at->setTimezone('Africa/Nairobi')->format('Y-m-d H:i'))->toBe('2026-05-03 14:00');
});

it('runs a meeting from its page: attendance, closing, then minutes to publication', function (): void {
    $this->actingAs($this->secretary->user)
        ->get(meetingUrl())
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('groups/meeting')
            ->has('members', 3)
            ->where('me', ['canRun' => true, 'canPublish' => true])
            ->where('started', true));

    $this->post(meetingUrl('/attendance'), ['marks' => [$this->secretary->id => 'present', $this->chair->id => 'late']])->assertSessionHasNoErrors();
    $this->post(meetingUrl('/close'))->assertSessionHasNoErrors();
    $this->put(meetingUrl('/minutes'), ['body' => 'Two present.', 'resolutions' => "Buy chairs\nOpen a bank account\n"])->assertSessionHasNoErrors();
    $this->post(meetingUrl('/minutes/review'))->assertSessionHasNoErrors();
    $this->actingAs($this->chair->user)->post(meetingUrl('/minutes/publish'))->assertSessionHasNoErrors();

    ($this->inGroup)(function (): void {
        $statuses = MeetingAttendance::query()->get()->mapWithKeys(fn (MeetingAttendance $m): array => [$m->member_id => $m->status])->all();
        $minutes = MeetingMinutes::query()->sole();
        expect($this->meeting->refresh()->status)->toBe(MeetingStatus::Held)
            ->and($statuses[$this->member->id])->toBe(AttendanceStatus::Absent)
            ->and($minutes->status)->toBe(MinutesStatus::Published)
            ->and($minutes->resolutions)->toBe(['Buy chairs', 'Open a bank account']);
    });

    $this->actingAs($this->member->user)
        ->get(meetingUrl())
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('meeting.my_attendance', 'absent')
            ->where('meeting.minutes.status', 'published')
            ->has('members', 0)
            ->where('me', ['canRun' => false, 'canPublish' => false]));
});

it('shows a refused step as a form error, and stops a member running the meeting', function (): void {
    $this->actingAs($this->secretary->user)->post(meetingUrl('/minutes/review'))->assertSessionHasErrors('meeting');

    $this->actingAs($this->member->user)->post(meetingUrl('/close'))->assertForbidden();
    $this->actingAs($this->member->user)->post(meetingUrl('/attendance'), ['marks' => [$this->member->id => 'present']])->assertForbidden();
});
