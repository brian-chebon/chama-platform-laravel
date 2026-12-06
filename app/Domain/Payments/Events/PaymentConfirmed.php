<?php

declare(strict_types=1);

namespace App\Domain\Payments\Events;

use App\Domain\Payments\Models\MpesaStkRequest;

/**
 * The money arrived: the prompt is paid.
 */
final class PaymentConfirmed extends PaymentSettled
{
    public readonly int $amountMinor;

    public function __construct(MpesaStkRequest $request)
    {
        parent::__construct($request);
        $this->amountMinor = ($request->paid_amount_minor ?? $request->amount_minor)->minor;
    }

    /**
     * @return array{payment_id: string, group_id: string, status: string, amount_minor: int, receipt: string|null}
     */
    public function broadcastWith(): array
    {
        return [
            'payment_id' => $this->paymentId,
            'group_id' => $this->groupId,
            'status' => 'paid',
            'amount_minor' => $this->amountMinor,
            'receipt' => $this->receipt,
        ];
    }
}
