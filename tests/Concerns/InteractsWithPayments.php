<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/**
 * A group with a treasurer, two members and a monthly schedule, for the M-Pesa tests. The fake gateway stands in for
 * Safaricom; callbacks are posted to the real webhook route in Daraja's format.
 *
 * @property Group $group
 * @property Membership $treasurer
 * @property Membership $member
 * @property Membership $other
 * @property ContributionSchedule $schedule
 */
trait InteractsWithPayments
{
    use InteractsWithGroups;

    protected function setUpPaymentGroup(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
        $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);

        [$this->treasurer, $this->member, $this->other, $this->schedule] = $this->inGroup(fn (): array => [
            Membership::factory()->role(MembershipRole::Treasurer)
                ->for(User::factory()->create(['name' => 'Zawadi Mfano', 'phone' => '+254700000001']))
                ->create(['member_no' => '0001', 'joined_at' => '2026-01-01']),
            Membership::factory()
                ->for(User::factory()->create(['name' => 'Baraka Mfano', 'phone' => '+254700000002']))
                ->create(['member_no' => '0002', 'joined_at' => '2026-01-01']),
            Membership::factory()
                ->for(User::factory()->create(['name' => 'Amani Mfano', 'phone' => '+254700000003']))
                ->create(['member_no' => '0003', 'joined_at' => '2026-01-01']),
            resolve(CreateSchedule::class)->handle('Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01')),
        ]);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function inGroup(callable $callback, ?Group $group = null): mixed
    {
        return resolve(CurrentGroup::class)->run($group ?? $this->group, $callback);
    }

    protected function gateway(): FakeGateway
    {
        $gateway = resolve(PaymentGateway::class);
        assert($gateway instanceof FakeGateway);

        return $gateway;
    }

    protected function callbackPath(?string $secret = null): string
    {
        return '/api/webhooks/mpesa/'.($secret ?? config()->string('services.mpesa.callback_secret')).'/stk';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function postCallback(array $payload, ?string $secret = null): TestResponse
    {
        return $this->postJson($this->callbackPath($secret), $payload);
    }
}
