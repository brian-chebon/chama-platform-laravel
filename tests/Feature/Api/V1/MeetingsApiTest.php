<?php

declare(strict_types=1);

use App\Domain\Fines\Actions\CreateFineRule;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\PublishMinutes;
use App\Domain\Meetings\Actions\ReviewMinutes;
use App\Domain\Meetings\Actions\SaveMinutes;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Models\MeetingAttendance;
use App\Domain\Meetings\Models\MeetingMinutes;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// Meetings over API v1 and offline sync (SPEC §9, §13, §14).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);
    [$this->chair, $this->treasurer, $this->member, $this->april, $this->may] = ($this->inGroup)(function (): array {
        $joined = ['joined_at' => '2026-01-01'];
        $chair = Membership::factory()->role(MembershipRole::Chairperson)->for(User::factory())->create($joined);
        $schedule = resolve(ScheduleMeeting::class);

        return [
            $chair,
            Membership::factory()->role(MembershipRole::Treasurer)->for(User::factory())->create($joined),
            Membership::factory()->for(User::factory())->create($joined),
            $schedule->handle($chair, 'April meeting', CarbonImmutable::parse('2026-04-05 14:00', 'Africa/Nairobi')),
            $schedule->handle($chair, 'May meeting', CarbonImmutable::parse('2026-05-03 14:00', 'Africa/Nairobi')),
        ];
    });
    resolve(CurrentGroup::class)->forget();
    $this->url = fn (string $path = ''): string => "/api/v1/groups/{$this->group->id}/meetings{$path}";
});

it('lists upcoming and past meetings for every member', function (): void {
    Sanctum::actingAs($this->member->user);

    $this->getJson(($this->url)('?when=upcoming'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'May meeting');
    $this->getJson(($this->url)('?when=past'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'April meeting');
    $this->getJson(($this->url)())->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonMissingPath('data.0.attendance');
});

it('lets only officials schedule, mark and close', function (): void {
    Sanctum::actingAs($this->member->user);

    $this->postJson(($this->url)(), ['title' => 'Mine', 'scheduled_at' => '2026-06-01T14:00:00+03:00'])->assertForbidden();
    $this->postJson(($this->url)("/{$this->april->id}/close"))->assertForbidden();
    $this->postJson(($this->url)("/{$this->april->id}/attendance"), ['marks' => [['member_id' => $this->member->id, 'status' => 'present']]])->assertForbidden();
});

it('marks, closes with fines, and tells the member their own mark', function (): void {
    ($this->inGroup)(fn () => resolve(CreateFineRule::class)->handle('Missed meeting', FineRuleType::Absence, Money::parse('200'), startsOn: CarbonImmutable::parse('2026-01-01')));
    Sanctum::actingAs($this->treasurer->user);

    $this->postJson(($this->url)("/{$this->april->id}/attendance"), ['marks' => [
        ['member_id' => $this->chair->id, 'status' => 'present'],
        ['member_id' => $this->treasurer->id, 'status' => 'late', 'arrived_at' => '2026-04-05T14:30:00+03:00'],
    ]])->assertOk()
        ->assertJsonPath('data.counts.present', 1)
        ->assertJsonPath('data.attendance', fn (array $rows): bool => collect($rows)->firstWhere('member.id', $this->treasurer->id)['arrived_at'] === '2026-04-05T11:30:00+00:00');

    $this->postJson(($this->url)("/{$this->april->id}/close"))
        ->assertOk()
        ->assertJsonPath('data.status', 'held')
        ->assertJsonPath('meta.marked_absent', 1)
        ->assertJsonPath('meta.fines', 1);

    Sanctum::actingAs($this->member->user);
    $this->getJson(($this->url)("/{$this->april->id}"))
        ->assertOk()
        ->assertJsonPath('data.my_attendance', 'absent')
        ->assertJsonMissingPath('data.attendance');
    expect(($this->inGroup)(fn (): int => Fine::query()->where('member_id', $this->member->id)->count()))->toBe(1);
});

it('refuses a mark for someone outside the group, and closing a meeting that hasn\'t started', function (): void {
    $stranger = resolve(CurrentGroup::class)->run($this->createGroupWithChart(), fn (): Membership => Membership::factory()->create());
    Sanctum::actingAs($this->chair->user);

    $this->postJson(($this->url)("/{$this->april->id}/attendance"), ['marks' => [['member_id' => $stranger->id, 'status' => 'present']]])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed');
    $this->postJson(($this->url)("/{$this->may->id}/close"))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'domain_rule');
});

it('shows members the minutes only once published', function (): void {
    Sanctum::actingAs($this->treasurer->user);
    $this->putJson(($this->url)("/{$this->april->id}/minutes"), ['body' => 'Twelve present.', 'resolutions' => ['Raise savings']])
        ->assertOk()
        ->assertJsonPath('data.minutes.status', 'draft');
    $this->postJson(($this->url)("/{$this->april->id}/minutes/review"))->assertForbidden();

    Sanctum::actingAs($this->member->user);
    $this->getJson(($this->url)("/{$this->april->id}"))->assertJsonPath('data.minutes', null);

    ($this->inGroup)(function (): void {
        resolve(ReviewMinutes::class)->handle($this->april, $this->chair);
        resolve(PublishMinutes::class)->handle($this->april, $this->chair);
    });
    $this->getJson(($this->url)("/{$this->april->id}"))
        ->assertJsonPath('data.minutes.status', 'published')
        ->assertJsonPath('data.minutes.resolutions.0', 'Raise savings');
});

describe('offline sync', function (): void {
    beforeEach(function (): void {
        $this->push = fn (array ...$mutations) => $this->postJson("/api/v1/groups/{$this->group->id}/sync/push", ['mutations' => $mutations]);
        $this->mutation = fn (string $type, array $payload, string $at = '2026-04-05T11:05:00.000Z'): array => [
            'id' => (string) str()->ulid(), 'idempotency_key' => (string) str()->ulid(), 'type' => $type,
            'recorded_at' => $at, 'payload' => $payload,
        ];
    });

    it('applies attendance marked offline, the last write winning', function (): void {
        Sanctum::actingAs($this->treasurer->user);

        ($this->push)(
            ($this->mutation)('attendance.marked', ['meeting_id' => $this->april->id, 'member_id' => $this->member->id, 'status' => 'late'], '2026-04-05T11:05:00.000Z'),
            ($this->mutation)('attendance.marked', ['meeting_id' => $this->april->id, 'member_id' => $this->member->id, 'status' => 'present'], '2026-04-05T11:01:00.000Z'),
        )->assertOk()
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.1.status', 'applied');

        // Applied in recorded_at order: present first, then late.
        expect(($this->inGroup)(fn (): AttendanceStatus => MeetingAttendance::query()->sole()->status))->toBe(AttendanceStatus::Late);
    });

    it('saves a minutes draft offline, and refuses both from a member', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        ($this->push)(($this->mutation)('minutes.draft_saved', ['meeting_id' => $this->april->id, 'body' => 'Written at the meeting', 'resolutions' => ['Buy chairs']]))
            ->assertJsonPath('results.0.status', 'applied');

        expect(($this->inGroup)(fn (): ?string => MeetingMinutes::query()->sole()->body))->toBe('Written at the meeting');

        Sanctum::actingAs($this->member->user);
        ($this->push)(
            ($this->mutation)('attendance.marked', ['meeting_id' => $this->april->id, 'member_id' => $this->member->id, 'status' => 'present']),
            ($this->mutation)('minutes.draft_saved', ['meeting_id' => $this->april->id, 'body' => 'Mine']),
        )->assertJsonPath('results.0.code', 'forbidden')->assertJsonPath('results.1.code', 'forbidden');
    });

    it('rejects a mark for a closed meeting as a domain rule, and an unknown meeting as not found', function (): void {
        ($this->inGroup)(fn () => resolve(SaveMinutes::class)->handle($this->april, $this->chair, 'x'));
        Sanctum::actingAs($this->chair->user);
        $this->postJson(($this->url)("/{$this->april->id}/close"))->assertOk();

        ($this->push)(
            ($this->mutation)('attendance.marked', ['meeting_id' => $this->april->id, 'member_id' => $this->member->id, 'status' => 'present']),
            ($this->mutation)('attendance.marked', ['meeting_id' => '01JE6Q4M2Z0000000000009999', 'member_id' => $this->member->id, 'status' => 'present']),
        )->assertJsonPath('results.0.code', 'domain_rule')->assertJsonPath('results.1.code', 'not_found');
    });

    it('sends meetings in the pull, again after a mark', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $first = $this->getJson("/api/v1/groups/{$this->group->id}/sync/pull")->assertOk();
        $meetings = collect($first->json('changes'))->where('model', 'meeting');

        expect($meetings->pluck('data.title')->sort()->values()->all())->toBe(['April meeting', 'May meeting']);

        $this->postJson(($this->url)("/{$this->april->id}/attendance"), ['marks' => [['member_id' => $this->member->id, 'status' => 'apology']]])->assertOk();

        $next = $this->getJson("/api/v1/groups/{$this->group->id}/sync/pull?cursor={$first->json('next_cursor')}")->assertOk();
        expect(collect($next->json('changes'))->where('model', 'meeting')->pluck('data.counts.apology')->all())->toBe([1]);
    });
});
