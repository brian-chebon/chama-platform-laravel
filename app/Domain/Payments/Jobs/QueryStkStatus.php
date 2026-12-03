<?php

declare(strict_types=1);

namespace App\Domain\Payments\Jobs;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Actions\SettleStkRequest;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\MpesaAccounts;
use App\Domain\Shared\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;

/**
 * When no callback has settled a prompt 90 seconds after it was sent, ask Safaricom (SPEC §10). While the person still
 * has it open the answer is "being processed", so ask again, a little later each time, up to ATTEMPTS times. After
 * that the request stays pending for the nightly reconciliation; it is never marked failed on a guess, because the
 * money may yet arrive.
 */
#[Queue(QueueName::Payments)]
#[Tries(3)]
#[Backoff([30, 120])]
final class QueryStkStatus implements ShouldQueue
{
    use Queueable;

    public const int ATTEMPTS = 5;

    public function __construct(
        public readonly string $groupId,
        public readonly string $requestId,
        public readonly int $attempt = 1,
    ) {}

    public function handle(PaymentGateway $gateway, MpesaAccounts $accounts, SettleStkRequest $settle, CurrentGroup $currentGroup): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group instanceof Group) {
            return;
        }

        $currentGroup->run($group, function () use ($gateway, $accounts, $settle): void {
            $request = MpesaStkRequest::query()->find($this->requestId);

            if (! $request instanceof MpesaStkRequest || ! $request->isPending() || $request->checkout_request_id === null) {
                return;
            }

            $outcome = $gateway->queryStatus($accounts->forCurrentGroup(), $request->checkout_request_id);
            $request->increment('queries');
            $settled = $settle->handle($request, $outcome);

            if ($settled->isPending() && $this->attempt < self::ATTEMPTS) {
                dispatch(new self($this->groupId, $this->requestId, $this->attempt + 1))
                    ->delay(now()->addSeconds(60 * $this->attempt));
            }
        });
    }
}
