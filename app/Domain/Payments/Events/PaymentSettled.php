<?php

declare(strict_types=1);

namespace App\Domain\Payments\Events;

use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Realtime\LiveEvent;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * An M-Pesa prompt settled (SPEC §10, §15), told to the member who paid and to whoever sent the prompt, so the pay
 * screen can stop polling `GET payments/{id}`. Polling stays as the fallback: a missed event costs a few seconds.
 */
abstract class PaymentSettled extends LiveEvent
{
    public readonly string $paymentId;

    public readonly string $groupId;

    public readonly ?string $receipt;

    /** @var list<string> */
    public readonly array $userIds;

    public function __construct(MpesaStkRequest $request)
    {
        $this->paymentId = $request->id;
        $this->groupId = $request->group_id;
        $this->receipt = $request->mpesa_receipt;
        $this->userIds = array_values(array_unique(array_map(strval(...), array_filter(
            [$request->member->user_id, $request->requested_by],
            fn (mixed $id): bool => $id !== null,
        ))));
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(fn (string $id): PrivateChannel => new PrivateChannel("user.{$id}"), $this->userIds);
    }
}
