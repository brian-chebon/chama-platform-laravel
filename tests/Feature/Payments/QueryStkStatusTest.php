<?php

declare(strict_types=1);

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Payments\Actions\RequestStkPush;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Gateway\GatewayUnavailable;
use App\Domain\Payments\Gateway\StkOutcome;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Shared\Money;
use Illuminate\Support\Facades\Bus;
use Tests\Concerns\InteractsWithPayments;

// No callback 90 s after a prompt: ask Safaricom (SPEC §10). Never guess "failed": the money may yet arrive.

uses(InteractsWithPayments::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    Bus::fake([QueryStkStatus::class]);

    $this->request = $this->inGroup(fn (): MpesaStkRequest => resolve(RequestStkPush::class)
        ->handle($this->member, $this->schedule, Money::parse('1000'), PhoneNumber::parse('+254700000002')));
    $this->query = fn (int $attempt = 1): QueryStkStatus => new QueryStkStatus($this->group->id, $this->request->id, $attempt);
});

function runQuery(QueryStkStatus $job): void
{
    app()->call($job->handle(...));
}

function queried(): MpesaStkRequest
{
    return test()->inGroup(fn (): MpesaStkRequest => MpesaStkRequest::query()->findOrFail(test()->request->id));
}

it('settles a prompt the query reports paid, at the requested amount and without a receipt', function (): void {
    runQuery(($this->query)());

    $request = queried();
    expect($request->status)->toBe(StkStatus::Paid)
        ->and($request->queries)->toBe(1)
        ->and($request->mpesa_receipt)->toBeNull()
        ->and($request->paid_amount_minor?->minor)->toBe(100_000)
        ->and($this->inGroup(fn (): int => Contribution::query()->count()))->toBe(1);
});

it('marks it failed when the query reports a failure', function (): void {
    $this->gateway()->queryWillSay(StkOutcome::failed($this->request->checkout_request_id, '1037', 'DS timeout user cannot be reached'));

    runQuery(($this->query)());

    expect(queried())->status->toBe(StkStatus::Failed)->result_code->toBe('1037');
});

it('asks again, later each time, while the person still has the prompt open, then leaves it to reconciliation', function (): void {
    $this->gateway()->queryWillSay(StkOutcome::pending($this->request->checkout_request_id, 'The transaction is being processed'));

    runQuery(($this->query)(1));
    Bus::assertDispatched(QueryStkStatus::class, fn (QueryStkStatus $job): bool => $job->attempt === 2 && $job->delay?->equalTo(now()->addSeconds(60)));

    runQuery(($this->query)(QueryStkStatus::ATTEMPTS));
    Bus::assertNotDispatched(QueryStkStatus::class, fn (QueryStkStatus $job): bool => $job->attempt > QueryStkStatus::ATTEMPTS);

    expect(queried())->status->toBe(StkStatus::Pending)->queries->toBe(2);
});

it('does nothing once a callback has settled the prompt', function (): void {
    $this->postCallback(FakeGateway::paidCallback($this->request->checkout_request_id, Money::parse('1000'), 'TDA1B2C3D4'))->assertOk();
    $this->gateway()->queryWillSay(StkOutcome::failed($this->request->checkout_request_id, '1032', 'Request cancelled by user'));

    runQuery(($this->query)());

    expect(queried())->status->toBe(StkStatus::Paid)->queries->toBe(0)->mpesa_receipt->toBe('TDA1B2C3D4');
});

it('lets the job retry when Safaricom is down', function (): void {
    $this->gateway()->breakDown();

    expect(fn () => runQuery(($this->query)()))->toThrow(GatewayUnavailable::class);
    expect(queried()->status)->toBe(StkStatus::Pending);
});
