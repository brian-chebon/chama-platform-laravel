<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Events\ContributionRecorded;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Meetings\Actions\CancelMeeting;
use App\Domain\Meetings\Actions\MarkAttendance;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Events\MeetingUpdated;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Notifications\Messages\PaymentConfirmed as PaymentConfirmedMessage;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Actions\RequestStkPush;
use App\Domain\Payments\Events\PaymentConfirmed;
use App\Domain\Payments\Events\PaymentFailed;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\InteractsWithPayments;
use Tests\Concerns\InteractsWithRealtime;

// Live updates (SPEC §15): what is sent when money is counted, a prompt settles or a meeting changes; never before the
// change commits, never while seeding, and only ids and counts on the group channel.

uses(InteractsWithPayments::class, InteractsWithRealtime::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    Bus::fake([QueryStkStatus::class]);
    $this->meeting = $this->inGroup(fn (): Meeting => resolve(ScheduleMeeting::class)
        ->handle($this->treasurer, 'April meeting', CarbonImmutable::parse('2026-04-10 08:00', 'Africa/Nairobi')));
});

/**
 * @return list<string>
 */
function liveChannelNames(object $event): array
{
    return array_map(fn (PrivateChannel $channel): string => $channel->name, $event->broadcastOn());
}

describe('meetings', function (): void {
    it('tells the group a mark was made, with the counts and not the names', function (): void {
        Event::fake([MeetingUpdated::class]);

        $this->inGroup(fn () => resolve(MarkAttendance::class)->handle($this->meeting, $this->member, AttendanceStatus::Late, $this->treasurer));

        Event::assertDispatched(MeetingUpdated::class, function (MeetingUpdated $event): bool {
            expect(liveChannelNames($event))->toBe(["private-group.{$this->group->id}"])
                ->and($event->broadcastAs())->toBe('MeetingUpdated')
                ->and($event->broadcastWith())->toBe([
                    'meeting_id' => $this->meeting->id,
                    'status' => 'scheduled',
                    'counts' => ['present' => 0, 'late' => 1, 'absent' => 0, 'apology' => 0],
                ]);

            return true;
        });
    });

    it('tells the group when a meeting is cancelled', function (): void {
        Event::fake([MeetingUpdated::class]);

        $this->inGroup(fn () => resolve(CancelMeeting::class)->handle($this->meeting, $this->treasurer, 'Rain'));

        Event::assertDispatched(MeetingUpdated::class, fn (MeetingUpdated $event): bool => $event->status === 'cancelled');
    });

    it('sends nothing when the change is rolled back', function (): void {
        $heard = 0;
        Event::listen(MeetingUpdated::class, function () use (&$heard): void {
            $heard++;
        });

        try {
            DB::transaction(function (): void {
                $this->inGroup(fn () => resolve(MarkAttendance::class)->handle($this->meeting, $this->member, AttendanceStatus::Present, $this->treasurer));

                throw new RuntimeException('the request failed after the mark');
            });
        } catch (RuntimeException) {
        }

        expect($heard)->toBe(0);

        $this->inGroup(fn () => resolve(MarkAttendance::class)->handle($this->meeting, $this->member, AttendanceStatus::Present, $this->treasurer));
        expect($heard)->toBe(1);
    });
});

describe('contributions', function (): void {
    it('tells the group money was counted, without who paid or how much', function (): void {
        Event::fake([ContributionRecorded::class]);

        $contribution = $this->inGroup(fn () => resolve(RecordContribution::class)->handle(
            $this->member, $this->schedule, Money::parse('500'), PaymentMethod::Cash, CarbonImmutable::parse('2026-04-10', 'Africa/Nairobi'), $this->treasurer,
        ));

        Event::assertDispatched(ContributionRecorded::class, function (ContributionRecorded $event) use ($contribution): bool {
            expect(liveChannelNames($event))->toBe(["private-group.{$this->group->id}"])
                ->and($event->broadcastWith())->toBe([
                    'contribution_id' => $contribution->id,
                    'schedule_id' => $this->schedule->id,
                    'received_on' => '2026-04-10',
                ]);

            return true;
        });
    });

    it('stays quiet while the demo history is seeded', function (): void {
        Event::fake([ContributionRecorded::class, MeetingUpdated::class]);

        Notifier::muted(fn () => $this->inGroup(function (): void {
            resolve(RecordContribution::class)->handle($this->member, $this->schedule, Money::parse('500'), PaymentMethod::Cash, CarbonImmutable::parse('2026-04-10', 'Africa/Nairobi'));
            resolve(MarkAttendance::class)->handle($this->meeting, $this->member, AttendanceStatus::Present, $this->treasurer);
        }));

        Event::assertNotDispatched(ContributionRecorded::class);
        Event::assertNotDispatched(MeetingUpdated::class);
    });
});

describe('M-Pesa prompts', function (): void {
    beforeEach(function (): void {
        // The treasurer sends the prompt to the member's phone: both of them are waiting on it.
        $this->request = $this->inGroup(fn (): MpesaStkRequest => resolve(RequestStkPush::class)
            ->handle($this->member, $this->schedule, Money::parse('1000'), PhoneNumber::parse('+254700000002'), $this->treasurer->user));
    });

    it('tells the payer and the treasurer the money arrived, once', function (): void {
        Event::fake([PaymentConfirmed::class]);
        $callback = FakeGateway::paidCallback($this->request->checkout_request_id, Money::parse('1000'), 'TDA1B2C3D4', CarbonImmutable::now());

        $this->postCallback($callback)->assertOk();
        $this->postCallback($callback)->assertOk();

        Event::assertDispatchedTimes(PaymentConfirmed::class, 1);
        Event::assertDispatched(PaymentConfirmed::class, function (PaymentConfirmed $event): bool {
            expect(liveChannelNames($event))->toBe(["private-user.{$this->member->user_id}", "private-user.{$this->treasurer->user_id}"])
                ->and($event->broadcastWith())->toBe([
                    'payment_id' => $this->request->id,
                    'group_id' => $this->group->id,
                    'status' => 'paid',
                    'amount_minor' => 100_000,
                    'receipt' => 'TDA1B2C3D4',
                ]);

            return true;
        });
    });

    it('tells them a refused prompt failed, with Safaricom\'s reason', function (): void {
        Event::fake([PaymentFailed::class, PaymentConfirmed::class]);

        $this->postCallback(FakeGateway::failedCallback($this->request->checkout_request_id, 1032, 'Request cancelled by user'))->assertOk();

        Event::assertDispatched(PaymentFailed::class, fn (PaymentFailed $event): bool => $event->broadcastWith() === [
            'payment_id' => $this->request->id,
            'group_id' => $this->group->id,
            'status' => 'failed',
            'reason' => 'Request cancelled by user',
        ]);
        Event::assertNotDispatched(PaymentConfirmed::class);
    });
});

describe('the inbox', function (): void {
    it('sends each new message to the person\'s own channel too, with live updates on', function (): void {
        $message = new PaymentConfirmedMessage($this->group->id, $this->group->name, 'KES 1,000.00', 'Monthly savings', 'TDA1B2C3D4');
        $user = $this->member->user;

        expect($message->via($user))->not->toContain('broadcast');

        $this->turnOnRealtime();

        expect($message->via($user))->toContain('database')->toContain('broadcast')
            ->and($user->receivesBroadcastNotificationsOn())->toBe("user.{$user->id}")
            ->and($message->broadcastType())->toBe('payment_confirmed')
            ->and($message->toBroadcast($user)->data)->toBe($message->toArray($user))
            ->and($message->toBroadcast($user)->queue)->toBe('notifications');
    });
});
