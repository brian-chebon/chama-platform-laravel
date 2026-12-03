<?php

declare(strict_types=1);

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Payments\Actions\ReceiveStkCallback;
use App\Domain\Payments\Actions\RequestStkPush;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Jobs\DeliverFakeCallback;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Shared\Money;
use App\Models\MpesaCallback;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithPayments;

// Safaricom's callback (SPEC §10): secret path, stored before any work, settled once, posted to the ledger.

uses(InteractsWithPayments::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    Bus::fake([QueryStkStatus::class]);

    $this->prompt = fn (string $amount = '1000'): MpesaStkRequest => $this->inGroup(fn (): MpesaStkRequest => resolve(RequestStkPush::class)
        ->handle($this->member, $this->schedule, Money::parse($amount), PhoneNumber::parse('+254700000002')));
});

/**
 * @return array{0: MpesaStkRequest, 1: Contribution|null}
 */
function settled(MpesaStkRequest $request): array
{
    return test()->inGroup(function () use ($request): array {
        $fresh = MpesaStkRequest::query()->findOrFail($request->id);

        return [$fresh, $fresh->contribution];
    });
}

it('records a paid prompt as an M-Pesa contribution, posted Dr 1000 / Cr 2000', function (): void {
    $request = ($this->prompt)();
    $at = CarbonImmutable::parse('2026-04-10 09:01:30', 'Africa/Nairobi');

    $this->postCallback(FakeGateway::paidCallback($request->checkout_request_id, Money::parse('1000'), 'TDA1B2C3D4', $at))
        ->assertOk()
        ->assertExactJson(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);

    [$paid, $contribution] = settled($request);
    expect($paid->status)->toBe(StkStatus::Paid)
        ->and($paid->mpesa_receipt)->toBe('TDA1B2C3D4')
        ->and($paid->paid_amount_minor?->minor)->toBe(100_000)
        ->and($paid->paid_at?->equalTo($at))->toBeTrue()
        ->and($paid->result_code)->toBe('0')
        ->and($contribution?->method)->toBe(PaymentMethod::Mpesa)
        ->and($contribution?->amount_minor->minor)->toBe(100_000)
        ->and($contribution?->member_id)->toBe($this->member->id)
        ->and($contribution?->idempotency_key)->toBe("mpesa-stk:{$request->checkout_request_id}")
        ->and($paid->journal_entry_id)->toBe($contribution?->journal_entry_id);

    $lines = $this->inGroup(fn () => JournalEntry::query()->findOrFail($paid->journal_entry_id)->lines()->with('account')->get());
    expect($lines->mapWithKeys(fn ($line): array => [$line->account->code => [$line->debit_minor, $line->credit_minor]])->sortKeys()->all())
        ->toBe(['1000' => [100_000, 0], '2000' => [0, 100_000]]);
});

it('keeps the raw body encrypted and marks the callback processed', function (): void {
    $request = ($this->prompt)();

    $this->postCallback(FakeGateway::paidCallback($request->checkout_request_id, Money::parse('1000')))->assertOk();

    $callback = MpesaCallback::query()->sole();
    expect($callback->checkout_request_id)->toBe($request->checkout_request_id)
        ->and($callback->outcome)->toBe('paid')
        ->and($callback->processed_at)->not->toBeNull()
        ->and($callback->payload['Body']['stkCallback']['ResultCode'])->toBe(0)
        // The body holds the payer's number: at rest it is ciphertext.
        ->and(DB::table('mpesa_callbacks')->value('payload'))->not->toContain('254700000000');
});

it('counts the money once however often Safaricom repeats the callback', function (): void {
    $request = ($this->prompt)();
    $body = FakeGateway::paidCallback($request->checkout_request_id, Money::parse('1000'), 'TDA1B2C3D4');

    $this->postCallback($body)->assertOk();
    $this->postCallback($body)->assertOk();

    expect($this->inGroup(fn (): int => Contribution::query()->count()))->toBe(1)
        ->and($this->inGroup(fn (): int => JournalEntry::query()->count()))->toBe(1)
        ->and(MpesaCallback::query()->pluck('outcome')->all())->toBe(['paid', 'paid']);
});

it('marks a cancelled prompt failed with Safaricom\'s reason, and posts nothing', function (): void {
    $request = ($this->prompt)();

    $this->postCallback(FakeGateway::failedCallback($request->checkout_request_id, 1032, 'Request cancelled by user'))->assertOk();

    [$failed, $contribution] = settled($request);
    expect($failed->status)->toBe(StkStatus::Failed)
        ->and($failed->result_code)->toBe('1032')
        ->and($failed->result_desc)->toBe('Request cancelled by user')
        ->and($contribution)->toBeNull()
        ->and($this->inGroup(fn (): int => JournalEntry::query()->count()))->toBe(0);
});

it('lets a late success win over an earlier failure, because the money is real', function (): void {
    $request = ($this->prompt)();

    $this->postCallback(FakeGateway::failedCallback($request->checkout_request_id, 1037, 'DS timeout user cannot be reached'))->assertOk();
    $this->postCallback(FakeGateway::paidCallback($request->checkout_request_id, Money::parse('1000'), 'TDA1B2C3D4'))->assertOk();

    [$paid, $contribution] = settled($request);
    expect($paid->status)->toBe(StkStatus::Paid)->and($contribution)->not->toBeNull();

    // But paid is final: a failure after it changes nothing.
    $this->postCallback(FakeGateway::failedCallback($request->checkout_request_id))->assertOk();
    expect(settled($request)[0]->status)->toBe(StkStatus::Paid);
});

it('records the amount Safaricom says was paid', function (): void {
    $request = ($this->prompt)('1000');

    $this->postCallback(FakeGateway::paidCallback($request->checkout_request_id, Money::parse('600')))->assertOk();

    [$paid, $contribution] = settled($request);
    expect($paid->amount_minor->minor)->toBe(100_000)
        ->and($paid->paid_amount_minor?->minor)->toBe(60_000)
        ->and($contribution?->amount_minor->minor)->toBe(60_000);
});

it('puts the money in 2900 unallocated receipts when the member left while the prompt was open', function (): void {
    $request = ($this->prompt)();
    $this->inGroup(fn () => $this->member->forceFill(['status' => MembershipStatus::Exited])->save());

    $this->postCallback(FakeGateway::paidCallback($request->checkout_request_id, Money::parse('1000'), 'TDA1B2C3D4'))->assertOk();

    [$paid, $contribution] = settled($request);
    $entry = $this->inGroup(fn (): JournalEntry => JournalEntry::query()->with('lines.account')->findOrFail($paid->journal_entry_id));
    expect($paid->status)->toBe(StkStatus::Paid)
        ->and($contribution)->toBeNull()
        ->and($entry->type)->toBe(EntryType::UnmatchedReceipt)
        ->and($entry->lines->map(fn ($line): string => $line->account->code)->sort()->values()->all())
        ->toBe([AccountCode::MpesaPaybill->value, AccountCode::UnallocatedReceipts->value]);
});

describe('what the webhook refuses or ignores', function (): void {
    it('answers 404 and stores nothing for a wrong secret', function (): void {
        $request = ($this->prompt)();

        $this->postCallback(FakeGateway::paidCallback($request->checkout_request_id, Money::parse('1000')), str_repeat('x', 36))
            ->assertNotFound();

        expect(MpesaCallback::query()->count())->toBe(0)
            ->and(settled($request)[0]->status)->toBe(StkStatus::Pending);
    });

    it('refuses every callback while the configured secret is too short to be safe', function (): void {
        config()->set('services.mpesa.callback_secret', 'short');

        $this->postCallback(['Body' => []], 'short')->assertNotFound();
    });

    it('checks the caller\'s IP when an allowlist is set', function (): void {
        config()->set('services.mpesa.callback_ips', ['196.201.214.200']);
        $request = ($this->prompt)();
        $body = FakeGateway::paidCallback($request->checkout_request_id, Money::parse('1000'));

        $this->postCallback($body)->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '196.201.214.200'])->postCallback($body)->assertOk();

        expect(settled($request)[0]->status)->toBe(StkStatus::Paid);
    });

    it('acknowledges but ignores a body that isn\'t a callback', function (): void {
        $this->postCallback(['Body' => ['stkCallback' => ['ResultCode' => 0]]])->assertOk();

        expect(MpesaCallback::query()->sole()->outcome)->toBe('invalid');
    });

    it('acknowledges but ignores a callback for a prompt nobody here sent', function (): void {
        $this->postCallback(FakeGateway::paidCallback('ws_CO_UNKNOWN', Money::parse('1000')))->assertOk();

        expect(MpesaCallback::query()->sole()->outcome)->toBe('unknown_request');
    });
});

it('completes demo prompts by itself a few seconds later (MPESA_FAKE_COMPLETE_AFTER)', function (): void {
    Bus::fake([QueryStkStatus::class, DeliverFakeCallback::class]);
    $this->app->instance(PaymentGateway::class, new FakeGateway(completeAfterSeconds: 5));

    $request = ($this->prompt)();

    Bus::assertDispatched(DeliverFakeCallback::class, function (DeliverFakeCallback $job) use ($request): bool {
        expect($job->delay?->equalTo(now()->addSeconds(5)))->toBeTrue();
        $job->handle(resolve(ReceiveStkCallback::class));

        return $job->payload['Body']['stkCallback']['CheckoutRequestID'] === $request->checkout_request_id;
    });
    expect(settled($request)[0]->status)->toBe(StkStatus::Paid);
});
