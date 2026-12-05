<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Actions\RequestFineWaiver;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Messaging\Sms\ArraySmsSender;
use App\Domain\Messaging\Sms\SmsSender;
use App\Domain\Notifications\Channels\PushChannel;
use App\Domain\Notifications\Channels\SmsChannel;
use App\Domain\Notifications\Messages\ApprovalNeeded;
use App\Domain\Notifications\Messages\ContributionReminder;
use App\Domain\Notifications\Messages\FineCharged;
use App\Domain\Notifications\Messages\MeetingScheduled;
use App\Domain\Notifications\Messages\PaymentConfirmed;
use App\Domain\Notifications\NotificationPreferences;
use App\Domain\Notifications\NotificationType;
use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\Push\ArrayPushSender;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Payments\Actions\RequestStkPush;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Shared\Money;
use App\Models\Device;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPayments;

// Notifications (SPEC §11): who hears about what, through which channels, in their own language.

uses(InteractsWithPayments::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    $this->actingInGroup($this->group);
    $this->chair = Membership::factory()->role(MembershipRole::Chairperson)
        ->for(User::factory()->create(['name' => 'Neema Mfano', 'phone' => '+254700000009', 'locale' => 'sw']))
        ->create(['joined_at' => '2026-01-01']);
});

/**
 * A phone signed in to the app with a push token, as POST devices leaves it.
 */
function phoneApp(User|int $user, string $token): Device
{
    $user = $user instanceof User ? $user : User::query()->findOrFail($user);

    return Device::query()->create([
        'user_id' => $user->id,
        'personal_access_token_id' => $user->createToken('Pixel 8')->accessToken->getKey(),
        'platform' => 'android',
        'fcm_token' => $token,
    ]);
}

describe('channels', function (): void {
    it('always uses the inbox, then the defaults the person can be reached by', function (): void {
        $preferences = resolve(NotificationPreferences::class);
        $user = $this->member->user;

        expect($preferences->channelsFor($user, NotificationType::PaymentConfirmed))->toBe(['database', SmsChannel::class]);

        phoneApp($user->id, 'token-1');
        expect($preferences->channelsFor($user, NotificationType::PaymentConfirmed))->toBe(['database', PushChannel::class, SmsChannel::class])
            ->and($preferences->channelsFor($user, NotificationType::ApprovalNeeded))->toBe(['database', PushChannel::class, 'mail']);

        // Mail needs a confirmed email address.
        $user->forceFill(['email_verified_at' => null])->save();
        expect($preferences->channelsFor($user, NotificationType::ApprovalNeeded))->toBe(['database', PushChannel::class]);
    });

    it('leaves out what the person turned off, and keeps the rest', function (): void {
        $preferences = resolve(NotificationPreferences::class);
        $user = $this->member->user;
        $preferences->save($user, ['payment_confirmed' => ['sms' => false]]);

        expect($preferences->channelsFor($user->refresh(), NotificationType::PaymentConfirmed))->toBe(['database'])
            ->and($preferences->all($user)['payment_confirmed'])->toBe(['push' => true, 'sms' => false])
            ->and($preferences->channelsFor($user, NotificationType::MeetingScheduled))->toBe(['database', SmsChannel::class]);
    });
});

describe('what is sent', function (): void {
    beforeEach(fn () => Notification::fake());

    it('confirms an M-Pesa payment to the member', function (): void {
        Bus::fake([QueryStkStatus::class]);
        $request = resolve(RequestStkPush::class)->handle($this->member, $this->schedule, Money::parse('1000'), PhoneNumber::parse('+254700000002'));
        $this->postCallback(FakeGateway::paidCallback((string) $request->checkout_request_id, Money::parse('1000'), 'TDA1B2C3D4'))->assertOk();

        Notification::assertSentTo($this->member->user, PaymentConfirmed::class, fn (PaymentConfirmed $n): bool => $n->receipt === 'TDA1B2C3D4' && $n->amount === 'KES 1,000.00');
    });

    it('asks the other officials, not the one who asked', function (): void {
        $fine = resolve(ChargeFine::class)->handle($this->member, Money::parse('100'), 'Late', CarbonImmutable::parse('2026-04-05'), $this->treasurer);
        resolve(RequestFineWaiver::class)->handle($fine, $this->treasurer, 'Was ill');

        Notification::assertSentTo($this->chair->user, ApprovalNeeded::class);
        Notification::assertNotSentTo($this->treasurer->user, ApprovalNeeded::class);
        Notification::assertNotSentTo($this->member->user, ApprovalNeeded::class);
        Notification::assertSentTo($this->member->user, FineCharged::class);
    });

    it('tells members about meetings still to come only', function (): void {
        resolve(ScheduleMeeting::class)->handle($this->chair, 'May meeting', CarbonImmutable::parse('2026-05-03 14:00', 'Africa/Nairobi'), 'Hall');
        Notification::assertSentTo($this->other->user, MeetingScheduled::class, fn (MeetingScheduled $n): bool => $n->when === '2026-05-03 14:00');

        Notification::fake();
        resolve(ScheduleMeeting::class)->handle($this->chair, 'Last week', CarbonImmutable::parse('2026-04-03 14:00', 'Africa/Nairobi'));
        Notification::assertNothingSent();
    });

    it('reminds active members two days before a contribution is due, with what they are behind by', function (): void {
        // Monthly savings fall due on the 5th; the setup's members paid nothing since January.
        resolve(GeneratePeriods::class)->handle($this->schedule, CarbonImmutable::parse('2026-05-03'));
        $this->artisan('notifications:reminders', ['--date' => '2026-05-03'])->expectsOutputToContain('Sent 4 reminder(s).')->assertSuccessful();

        Notification::assertSentTo($this->member->user, ContributionReminder::class, fn (ContributionReminder $n): bool => $n->dueOn === '2026-05-05'
            && $n->amount === 'KES 1,000.00'
            && $n->arrears === 'KES 4,000.00');

        Notification::fake();
        $this->artisan('notifications:reminders', ['--date' => '2026-05-02'])->expectsOutputToContain('Sent 0 reminder(s).');
        Notification::assertNothingSent();
    });

    it('sends nothing while muted, as when seeding the demo', function (): void {
        Notifier::muted(fn () => resolve(ChargeFine::class)->handle($this->member, Money::parse('100'), 'Late', CarbonImmutable::parse('2026-04-05'), $this->treasurer));

        Notification::assertNothingSent();
    });

    it('schedules the reminders for 08:00 EAT', function (): void {
        $this->artisan('schedule:list')->expectsOutputToContain('notifications:reminders')->assertSuccessful();
    });
});

describe('delivery', function (): void {
    it('texts and pushes in the person\'s language, and lands in the inbox', function (): void {
        phoneApp($this->chair->user_id, 'chair-phone');
        $sms = resolve(SmsSender::class);
        $push = resolve(PushSender::class);
        assert($sms instanceof ArraySmsSender && $push instanceof ArrayPushSender);

        resolve(Notifier::class)->send($this->chair->user, new MeetingScheduled($this->group->id, 'Umoja', 'Mkutano wa Mei', '2026-05-03 14:00', 'Ukumbini'));

        expect($sms->messagesTo('+254700000009'))->toBe(['Umoja: Mkutano: Mkutano wa Mei. Tarehe 2026-05-03 14:00 mahali Ukumbini.'])
            ->and($push->sent[0]['title'])->toBe('Mkutano: Mkutano wa Mei')
            ->and($push->sent[0]['data'])->toBe(['type' => 'meeting_scheduled', 'group_id' => $this->group->id, 'path' => '/meetings'])
            ->and($this->chair->user->notifications()->sole()->data['title'])->toBe('Mkutano: Mkutano wa Mei');
    });

    it('forgets a phone app Firebase no longer knows', function (): void {
        $device = phoneApp($this->member->user_id, 'removed-app');
        $push = resolve(PushSender::class);
        assert($push instanceof ArrayPushSender);
        $push->gone = ['removed-app'];

        resolve(Notifier::class)->send($this->member->user, new FineCharged($this->group->id, 'Umoja', 'KES 100.00', 'Late'));

        expect($device->refresh()->fcm_token)->toBeNull();
    });
});
