<?php

declare(strict_types=1);

namespace App\Domain\Payments\Events;

use App\Domain\Payments\Models\MpesaStkRequest;

/**
 * The prompt was refused, cancelled or timed out on the phone. A late callback can still turn it paid, which then
 * sends PaymentConfirmed.
 */
final class PaymentFailed extends PaymentSettled
{
    public readonly ?string $reason;

    public function __construct(MpesaStkRequest $request)
    {
        parent::__construct($request);
        $this->reason = $request->result_desc;
    }

    /**
     * @return array{payment_id: string, group_id: string, status: string, reason: string|null}
     */
    public function broadcastWith(): array
    {
        return [
            'payment_id' => $this->paymentId,
            'group_id' => $this->groupId,
            'status' => 'failed',
            'reason' => $this->reason,
        ];
    }
}
