<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Models\Membership;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Shared\Money;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithPayments;

// Pay by M-Pesa: POST /api/v1/groups/{g}/payments/stk and GET .../payments/{p} (SPEC §10, §13).

uses(InteractsWithPayments::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    // The status query is queued for 90 s later; these tests look at the request itself.
    Bus::fake([QueryStkStatus::class]);
});

function stkPush(array $body = []): array
{
    return [...['schedule_id' => test()->schedule->id, 'amount_minor' => 100_000], ...$body];
}

function payAs(Membership $member): void
{
    Sanctum::actingAs($member->user);
}

it('sends a prompt to the member\'s own phone and answers 202 with the pending payment', function (): void {
    payAs($this->member);

    $response = $this->postJson("/api/v1/groups/{$this->group->id}/payments/stk", stkPush())
        ->assertAccepted()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.amount.minor', 100_000)
        ->assertJsonPath('data.member.member_no', '0002')
        ->assertJsonPath('data.phone', '+2547•••••002')
        ->assertJsonPath('data.mpesa_receipt', null)
        ->assertJsonPath('data.result', null);

    $push = $this->gateway()->pushes[0]['push'];
    expect($this->gateway()->pushes)->toHaveCount(1)
        ->and($push->msisdn())->toBe('254700000002')
        ->and($push->shillings())->toBe(1000)
        ->and($push->accountReference)->toBe('0002')
        ->and($push->description)->toBe('Monthly savin')
        ->and($push->callbackUrl)->toBe('https://chama.example.com/api/webhooks/mpesa/test-callback-secret-0123456789abcdef/stk');

    $request = $this->inGroup(fn (): MpesaStkRequest => MpesaStkRequest::query()->findOrFail($response->json('data.id')));
    expect($request->checkout_request_id)->toBe($this->gateway()->lastCheckoutRequestId())
        ->and($request->requested_by)->toBe($this->member->user_id);

    // Nothing is posted until Safaricom says the money arrived.
    expect($this->inGroup(fn (): int => Contribution::query()->count()))->toBe(0);
    Bus::assertDispatched(QueryStkStatus::class, fn (QueryStkStatus $job): bool => $job->requestId === $request->id
        && $job->groupId === $this->group->id
        && $job->attempt === 1
        && $job->delay?->equalTo(now()->addSeconds(90)));
});

it('prompts another Kenyan number when one is given', function (): void {
    payAs($this->member);

    $this->postJson("/api/v1/groups/{$this->group->id}/payments/stk", stkPush(['phone' => '0712 345 678']))
        ->assertAccepted()
        ->assertJsonPath('data.phone', '+2547•••••678');

    expect($this->gateway()->pushes[0]['push']->msisdn())->toBe('254712345678');
});

it('refuses what M-Pesa would refuse, before calling Safaricom', function (array $body, string $detail): void {
    payAs($this->member);

    $this->postJson("/api/v1/groups/{$this->group->id}/payments/stk", stkPush($body))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'domain_rule')
        ->assertJsonPath('detail', $detail);

    expect($this->gateway()->pushes)->toBe([]);
})->with([
    'cents' => [['amount_minor' => 100_050], 'M-Pesa takes whole shillings only.'],
    'too much' => [['amount_minor' => 25_000_100], 'M-Pesa takes between KES 1 and KES 250,000 in one payment.'],
    'a foreign number' => [['phone' => '+447700900123'], 'M-Pesa prompts go to Kenyan mobile numbers only.'],
]);

it('validates the body, and reads another group\'s schedule as unknown', function (): void {
    payAs($this->member);
    $elsewhere = $this->createGroupWithChart();
    $foreign = $this->inGroup(fn () => resolve(CreateSchedule::class)->handle(
        'Theirs', Money::parse('100'), Frequency::Monthly, 5, now()->toImmutable(),
    ), $elsewhere);

    $this->postJson("/api/v1/groups/{$this->group->id}/payments/stk", ['schedule_id' => $foreign->id, 'amount_minor' => 50])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['schedule_id', 'amount_minor'], 'errors');
});

it('refuses a closed schedule', function (): void {
    payAs($this->member);
    $this->inGroup(fn () => $this->schedule->forceFill(['active' => false])->save());

    $this->postJson("/api/v1/groups/{$this->group->id}/payments/stk", stkPush())
        ->assertUnprocessable()
        ->assertJsonPath('detail', 'The schedule "Monthly savings" is not active.');
});

it('sends one prompt at a time per member', function (): void {
    payAs($this->member);
    $url = "/api/v1/groups/{$this->group->id}/payments/stk";

    $first = $this->postJson($url, stkPush())->assertAccepted();
    $this->postJson($url, stkPush())
        ->assertUnprocessable()
        ->assertJsonPath('detail', 'A payment prompt is already on its way to your phone. Finish or cancel it first, then try again.');

    // Once the first has an answer, or two minutes have passed, the member can try again.
    $this->inGroup(fn () => MpesaStkRequest::query()->whereKey($first->json('data.id'))->update(['status' => StkStatus::Failed]));
    $this->postJson($url, stkPush())->assertAccepted();

    $this->travel(121)->seconds();
    $this->postJson($url, stkPush())->assertAccepted();
    expect($this->gateway()->pushes)->toHaveCount(3);
});

describe('an Idempotency-Key', function (): void {
    it('answers a retry with the first payment, without ringing the phone again', function (): void {
        payAs($this->member);
        $url = "/api/v1/groups/{$this->group->id}/payments/stk";
        $key = ['Idempotency-Key' => '01JE6Q4M2Z0000000000000950'];

        $first = $this->postJson($url, stkPush(), $key)->assertAccepted()->assertHeaderMissing('Idempotent-Replayed');
        $again = $this->postJson($url, stkPush(), $key)->assertAccepted()->assertHeader('Idempotent-Replayed', 'true');

        expect($again->json('data.id'))->toBe($first->json('data.id'))
            ->and($this->gateway()->pushes)->toHaveCount(1)
            ->and($this->inGroup(fn (): int => MpesaStkRequest::query()->count()))->toBe(1);
    });

    it('answers the first payment however it ended, even once the member could not pay any more', function (): void {
        payAs($this->member);
        $url = "/api/v1/groups/{$this->group->id}/payments/stk";
        $key = ['Idempotency-Key' => 'retry-after-a-dropped-connection'];
        $first = $this->postJson($url, stkPush(), $key)->assertAccepted();

        $this->inGroup(fn () => MpesaStkRequest::query()->whereKey($first->json('data.id'))->update(['status' => StkStatus::Failed]));
        $this->inGroup(fn () => $this->schedule->forceFill(['active' => false])->save());

        $this->postJson($url, stkPush(), $key)->assertAccepted()->assertJsonPath('data.status', 'failed');
        expect($this->gateway()->pushes)->toHaveCount(1);
    });

    it('refuses the same key for a different amount', function (): void {
        payAs($this->member);
        $url = "/api/v1/groups/{$this->group->id}/payments/stk";
        $key = ['Idempotency-Key' => '01JE6Q4M2Z0000000000000950'];
        $this->postJson($url, stkPush(), $key)->assertAccepted();

        $this->postJson($url, stkPush(['amount_minor' => 50_000]), $key)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'idempotency_conflict');
        expect($this->gateway()->pushes)->toHaveCount(1);
    });

    it('is checked for shape, and belongs to the member who sent it', function (): void {
        payAs($this->member);
        $url = "/api/v1/groups/{$this->group->id}/payments/stk";

        $this->postJson($url, stkPush(), ['Idempotency-Key' => 'short'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('errors.idempotency_key.0', 'The Idempotency-Key header must be 8 to 64 letters, digits, dashes or underscores.');

        $key = ['Idempotency-Key' => '01JE6Q4M2Z0000000000000950'];
        $this->postJson($url, stkPush(), $key)->assertAccepted();
        payAs($this->other);
        $this->postJson($url, stkPush(), $key)->assertAccepted()->assertHeaderMissing('Idempotent-Replayed');

        expect($this->gateway()->pushes)->toHaveCount(2);
    });
});

it('keeps a refused prompt as failed and shows Safaricom\'s reason', function (): void {
    payAs($this->member);
    $this->gateway()->refuse('Invalid PhoneNumber');

    $this->postJson("/api/v1/groups/{$this->group->id}/payments/stk", stkPush())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'domain_rule')
        ->assertJsonPath('detail', "M-Pesa didn't accept the request: Invalid PhoneNumber");

    $request = $this->inGroup(fn (): MpesaStkRequest => MpesaStkRequest::query()->sole());
    expect($request->status)->toBe(StkStatus::Failed)
        ->and($request->checkout_request_id)->toBeNull()
        ->and($request->result_desc)->toBe("M-Pesa didn't accept the request: Invalid PhoneNumber");
    Bus::assertNotDispatched(QueryStkStatus::class);
});

it('answers 503 when Safaricom can\'t be reached', function (): void {
    payAs($this->member);
    $this->gateway()->breakDown();

    $this->postJson("/api/v1/groups/{$this->group->id}/payments/stk", stkPush())
        ->assertStatus(503)
        ->assertJsonPath('code', 'payment_gateway_unavailable');

    expect($this->inGroup(fn (): StkStatus => MpesaStkRequest::query()->sole()->status))->toBe(StkStatus::Failed);
});

it('limits prompts to 10 an hour per person', function (): void {
    payAs($this->member);
    $url = "/api/v1/groups/{$this->group->id}/payments/stk";

    foreach (range(1, 10) as $i) {
        $this->travel(3)->minutes();
        $this->postJson($url, stkPush())->assertAccepted();
    }

    $this->travel(3)->minutes();
    $this->postJson($url, stkPush())->assertTooManyRequests();
});

describe('showing a payment', function (): void {
    beforeEach(function (): void {
        payAs($this->member);
        $this->paymentId = $this->postJson("/api/v1/groups/{$this->group->id}/payments/stk", stkPush())->json('data.id');
    });

    it('shows a member their own payment and an official everyone\'s', function (Closure $who): void {
        payAs($who->call($this));

        $this->getJson("/api/v1/groups/{$this->group->id}/payments/{$this->paymentId}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->paymentId)
            ->assertJsonPath('data.schedule.name', 'Monthly savings');
    })->with([
        'the member' => [fn (): Membership => $this->member],
        'the treasurer' => [fn (): Membership => $this->treasurer],
    ]);

    it('answers 404 to another member and to another group', function (): void {
        payAs($this->other);
        $this->getJson("/api/v1/groups/{$this->group->id}/payments/{$this->paymentId}")->assertNotFound();

        $elsewhere = $this->createGroupWithChart();
        $stranger = $this->inGroup(fn (): Membership => Membership::factory()->for(User::factory())->create(), $elsewhere);
        payAs($stranger);
        $this->getJson("/api/v1/groups/{$elsewhere->id}/payments/{$this->paymentId}")->assertNotFound();
    });
});
