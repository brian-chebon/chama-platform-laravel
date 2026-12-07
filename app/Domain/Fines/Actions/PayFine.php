<?php

declare(strict_types=1);

namespace App\Domain\Fines\Actions;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FinePayment;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The treasurer records money received for a fine (SPEC §4, §6): Dr cash with the treasurer or the M-Pesa paybill,
 * Cr the member's fines receivable. A fine may be paid in parts; it is paid when nothing is left. A repeated key
 * (a double submit) records the payment once.
 */
final readonly class PayFine
{
    public function __construct(private LedgerService $ledger, private CurrentGroup $currentGroup) {}

    /**
     * @throws InvalidFine
     */
    public function handle(
        Fine $fine,
        Money $amount,
        PaymentMethod $method,
        CarbonImmutable $receivedOn,
        ?Membership $by,
        ?string $idempotencyKey = null,
    ): FinePayment {
        // The treasurer records money handed over; a member's own M-Pesa prompt has no official, Safaricom vouches
        // for it (SPEC §10).
        if ($by instanceof Membership ? $by->role !== MembershipRole::Treasurer || ! $by->isActive() : $method !== PaymentMethod::Mpesa) {
            throw InvalidFine::notTreasurer();
        }

        if ($idempotencyKey !== null && ($earlier = FinePayment::query()->where('idempotency_key', $idempotencyKey)->first()) instanceof FinePayment) {
            return $earlier;
        }

        if (! $amount->isPositive()) {
            throw InvalidFine::notPositive();
        }

        $today = CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();

        if ($receivedOn->toDateString() > $today->toDateString()) {
            throw InvalidFine::futureDate();
        }

        return DB::transaction(function () use ($fine, $amount, $method, $receivedOn, $by, $idempotencyKey): FinePayment {
            $locked = Fine::query()->with('member')->lockForUpdate()->whereKey($fine->getKey())->firstOrFail();

            if (! $locked->isOutstanding()) {
                throw InvalidFine::notOwed();
            }

            if ($amount->greaterThan($locked->remaining())) {
                throw InvalidFine::overpaid($locked->remaining()->format());
            }

            // The ledger entry names the payment as its source, so the payment's id comes first and the row after.
            $payment = new FinePayment([
                'fine_id' => $locked->getKey(),
                'amount_minor' => $amount,
                'method' => $method,
                'received_on' => $receivedOn->toDateString(),
                'recorded_by' => $by?->getKey(),
                'idempotency_key' => $idempotencyKey,
            ]);
            $payment->setAttribute('id', (string) Str::ulid());

            $entry = $this->ledger->post(new EntryData(
                type: EntryType::FinePaid,
                description: "Fine paid by member {$locked->member->member_no}: {$locked->reason}",
                lines: [
                    LineData::debit($method->receivingAccount(), $amount),
                    LineData::credit(AccountCode::FinesReceivable, $amount, $locked->member),
                ],
                effectiveDate: $receivedOn,
                idempotencyKey: "fine-payment:{$payment->getKey()}",
                source: $payment,
                createdBy: $by?->user_id,
            ));

            $payment->setAttribute('journal_entry_id', $entry->getKey());
            $payment->save();
            $paid = $locked->paid_minor->plus($amount);
            $locked->forceFill([
                'paid_minor' => $paid,
                'status' => $paid->equals($locked->amount_minor) ? FineStatus::Paid : FineStatus::Outstanding,
            ])->save();

            return $payment;
        });
    }
}
