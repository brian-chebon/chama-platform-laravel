<?php

declare(strict_types=1);

use App\Domain\Fines\Actions\CreateFineRule;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Meetings\Actions\CancelMeeting;
use App\Domain\Meetings\Actions\CloseMeeting;
use App\Domain\Meetings\Actions\MarkAttendance;
use App\Domain\Meetings\Actions\PublishMinutes;
use App\Domain\Meetings\Actions\ReviewMinutes;
use App\Domain\Meetings\Actions\SaveMinutes;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Enums\MinutesStatus;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendance;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;

// Meetings (SPEC §9): officials schedule them and mark attendance; closing one marks the rest absent and charges the
// absence and late-arrival rules (SPEC §6); minutes go draft → reviewed → published.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $joined = ['joined_at' => '2026-01-01'];
    $this->chair = Membership::factory()->role(MembershipRole::Chairperson)->create($joined);
    $this->treasurer = Membership::factory()->role(MembershipRole::Treasurer)->create($joined);
    $this->secretary = Membership::factory()->role(MembershipRole::Secretary)->create($joined);
    $this->a = Membership::factory()->create($joined);
    $this->b = Membership::factory()->create($joined);
    $this->c = Membership::factory()->create($joined);
    $this->meeting = resolve(ScheduleMeeting::class)->handle($this->secretary, 'April meeting', CarbonImmutable::parse('2026-04-05 14:00', 'Africa/Nairobi'), 'Chair\'s home');
});

function meetingRule(FineRuleType $type, string $amount, string $startsOn = '2026-01-01'): FineRule
{
    return resolve(CreateFineRule::class)->handle($type->value, $type, Money::parse($amount), startsOn: CarbonImmutable::parse($startsOn));
}

function mark(Membership $member, AttendanceStatus $status, ?Membership $by = null, ?string $arrived = null): MeetingAttendance
{
    return resolve(MarkAttendance::class)->handle(
        test()->meeting,
        $member,
        $status,
        $by ?? test()->treasurer,
        $arrived === null ? null : CarbonImmutable::parse($arrived, 'Africa/Nairobi'),
    );
}

/**
 * @return array<string, string> member ID => status
 */
function marks(): array
{
    return MeetingAttendance::query()->get()->mapWithKeys(fn (MeetingAttendance $m): array => [$m->member_id => $m->status->value])->all();
}

describe('scheduling and marking', function (): void {
    it('puts a meeting in the calendar, for officials only', function (): void {
        expect($this->meeting->status)->toBe(MeetingStatus::Scheduled)
            ->and($this->meeting->scheduled_at->setTimezone('Africa/Nairobi')->format('Y-m-d H:i'))->toBe('2026-04-05 14:00')
            ->and($this->meeting->created_by)->toBe($this->secretary->id);

        expect(fn () => resolve(ScheduleMeeting::class)->handle($this->a, 'Mine', CarbonImmutable::now()))->toThrow(MeetingRefused::class, 'Only an official')
            ->and(fn () => resolve(ScheduleMeeting::class)->handle($this->chair, '  ', CarbonImmutable::now()))->toThrow(MeetingRefused::class, 'title');
    });

    it('replaces a mark when an official marks the member again', function (): void {
        mark($this->a, AttendanceStatus::Absent);
        mark($this->a, AttendanceStatus::Late, $this->chair, '2026-04-05 14:35');

        $mark = MeetingAttendance::query()->sole();
        expect($mark->status)->toBe(AttendanceStatus::Late)
            ->and($mark->marked_by)->toBe($this->chair->id)
            ->and($mark->arrived_at?->setTimezone('Africa/Nairobi')->format('H:i'))->toBe('14:35');
    });

    it('refuses a mark from a member, an arrival time for an absence, and someone who joined later', function (): void {
        $newcomer = Membership::factory()->create(['joined_at' => '2026-04-08']);

        expect(fn (): MeetingAttendance => mark($this->b, AttendanceStatus::Present, $this->a))->toThrow(MeetingRefused::class, 'Only an official')
            ->and(fn (): MeetingAttendance => mark($this->b, AttendanceStatus::Absent, null, '2026-04-05 14:00'))->toThrow(MeetingRefused::class, 'arrival time')
            ->and(fn (): MeetingAttendance => mark($newcomer, AttendanceStatus::Present))->toThrow(MeetingRefused::class, 'was not in the group');
    });
});

describe('closing a meeting', function (): void {
    it('marks the rest absent and fines absences and late arrivals, never an apology', function (): void {
        meetingRule(FineRuleType::Absence, '200');
        meetingRule(FineRuleType::LateArrival, '50');
        mark($this->chair, AttendanceStatus::Present);
        mark($this->treasurer, AttendanceStatus::Present);
        mark($this->secretary, AttendanceStatus::Present);
        mark($this->a, AttendanceStatus::Late, null, '2026-04-05 14:40');
        mark($this->b, AttendanceStatus::Apology);

        $closed = resolve(CloseMeeting::class)->handle($this->meeting, $this->chair);

        $fines = Fine::query()->get()->mapWithKeys(fn (Fine $f): array => [$f->member_id => [$f->amount_minor->minor, $f->charged_on->toDateString(), $f->meeting_id]])->all();
        expect($closed['marked_absent'])->toBe(1)
            ->and($closed['fines'])->toBe(2)
            ->and($closed['meeting']->status)->toBe(MeetingStatus::Held)
            ->and($closed['meeting']->closed_by)->toBe($this->chair->id)
            ->and(marks()[$this->c->id])->toBe('absent')
            ->and($fines)->toBe([
                $this->a->id => [5_000, '2026-04-05', $this->meeting->id],
                $this->c->id => [20_000, '2026-04-05', $this->meeting->id],
            ])
            ->and(resolve(LedgerService::class)->balance(AccountCode::FinesReceivable, $this->c)->equals(Money::parse('200')))->toBeTrue()
            ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
    });

    it('charges only rules that were on that day, and only members still in the group', function (): void {
        meetingRule(FineRuleType::Absence, '200', '2026-04-06');
        $off = meetingRule(FineRuleType::LateArrival, '50');
        $off->forceFill(['active' => false])->save();
        $this->b->forceFill(['status' => MembershipStatus::Exited])->save();
        mark($this->a, AttendanceStatus::Late);

        $closed = resolve(CloseMeeting::class)->handle($this->meeting, $this->chair);

        expect($closed['fines'])->toBe(0)
            ->and(array_key_exists($this->b->id, marks()))->toBeFalse();
    });

    it('makes attendance final, and refuses a second close, a future meeting and a cancelled one', function (): void {
        $later = resolve(ScheduleMeeting::class)->handle($this->chair, 'May meeting', CarbonImmutable::parse('2026-05-03 14:00', 'Africa/Nairobi'));
        $cancelled = resolve(ScheduleMeeting::class)->handle($this->chair, 'Extra meeting', CarbonImmutable::parse('2026-04-08 14:00', 'Africa/Nairobi'));
        resolve(CancelMeeting::class)->handle($cancelled, $this->chair, 'The hall was booked');
        resolve(CloseMeeting::class)->handle($this->meeting, $this->chair);

        expect(fn (): MeetingAttendance => mark($this->a, AttendanceStatus::Present))->toThrow(MeetingRefused::class, 'closed or cancelled')
            ->and(fn () => resolve(CloseMeeting::class)->handle($this->meeting, $this->chair))->toThrow(MeetingRefused::class, 'closed or cancelled')
            ->and(fn () => resolve(CloseMeeting::class)->handle($later, $this->chair))->toThrow(MeetingRefused::class, 'once it has started')
            ->and(fn () => resolve(CloseMeeting::class)->handle($cancelled, $this->chair))->toThrow(MeetingRefused::class, 'closed or cancelled')
            ->and($cancelled->refresh()->cancel_reason)->toBe('The hall was booked');
    });
});

describe('minutes', function (): void {
    it('go from draft to reviewed to published, by the secretary or the chair', function (): void {
        $draft = resolve(SaveMinutes::class)->handle($this->meeting, $this->treasurer, "Twelve present.\n", ['  Raise savings to KES 1,500 ', '']);

        expect($draft->status)->toBe(MinutesStatus::Draft)
            ->and($draft->body)->toBe('Twelve present.')
            ->and($draft->resolutions)->toBe(['Raise savings to KES 1,500']);

        expect(fn () => resolve(ReviewMinutes::class)->handle($this->meeting, $this->treasurer))->toThrow(MeetingRefused::class, 'secretary or the chairperson')
            ->and(fn () => resolve(PublishMinutes::class)->handle($this->meeting, $this->secretary))->toThrow(MeetingRefused::class, 'must be');

        resolve(ReviewMinutes::class)->handle($this->meeting, $this->secretary);
        // An edit after review needs a new review.
        expect(resolve(SaveMinutes::class)->handle($this->meeting, $this->secretary, 'Thirteen present.')->status)->toBe(MinutesStatus::Draft);
        resolve(ReviewMinutes::class)->handle($this->meeting, $this->secretary);
        $published = resolve(PublishMinutes::class)->handle($this->meeting, $this->chair);

        expect($published->status)->toBe(MinutesStatus::Published)
            ->and($published->published_by)->toBe($this->chair->id)
            ->and(fn () => resolve(SaveMinutes::class)->handle($this->meeting, $this->secretary, 'Changed'))->toThrow(MeetingRefused::class, 'can no longer change');
    });

    it('refuses empty minutes and minutes for a cancelled meeting', function (): void {
        expect(fn () => resolve(SaveMinutes::class)->handle($this->meeting, $this->secretary, '   '))->toThrow(MeetingRefused::class, 'empty');

        resolve(CancelMeeting::class)->handle($this->meeting, $this->chair);

        expect(fn () => resolve(SaveMinutes::class)->handle($this->meeting, $this->secretary, 'Notes'))->toThrow(MeetingRefused::class, 'cancelled');
    });
});

it('keeps each group\'s meetings to itself', function (): void {
    $this->actingInGroup($this->createGroupWithChart());

    expect(Meeting::query()->count())->toBe(0);
});
