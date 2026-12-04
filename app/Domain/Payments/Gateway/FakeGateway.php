<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use App\Domain\Payments\Jobs\DeliverFakeCallback;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Stands in for Safaricom in tests and the demo (MPESA_DRIVER=fake). Nothing leaves the machine.
 *
 * - With $completeAfterSeconds set (the demo), every prompt is "paid" that many seconds later by a callback in
 *   Daraja's own format, so the whole path runs: inbox, queued job, settlement, ledger.
 * - Tests leave it unset and drive the outcome themselves: refuse(), breakDown(), queryWillSay(), and the callback
 *   builders below.
 */
final class FakeGateway implements PaymentGateway
{
    /** @var list<array{account: MpesaAccount, push: StkPush, accepted: StkPushAccepted}> */
    public array $pushes = [];

    /** @var list<array{account: MpesaAccount, confirmation: string, validation: string}> */
    public array $c2bRegistrations = [];

    /** @var array<string, StkOutcome> */
    private array $queryAnswers = [];

    private ?string $refusal = null;

    private bool $down = false;

    public function __construct(private readonly ?int $completeAfterSeconds = null) {}

    public function initiateCollection(MpesaAccount $account, StkPush $push): StkPushAccepted
    {
        if ($this->down) {
            throw GatewayUnavailable::because('the fake gateway is down.');
        }

        if ($this->refusal !== null) {
            throw GatewayRefused::because($this->refusal);
        }

        $accepted = new StkPushAccepted(
            'fake-'.Str::lower((string) Str::ulid()),
            'ws_CO_'.Str::upper((string) Str::ulid()),
            'Success. Request accepted for processing',
        );
        $this->pushes[] = ['account' => $account, 'push' => $push, 'accepted' => $accepted];

        if ($this->completeAfterSeconds !== null) {
            dispatch(new DeliverFakeCallback(self::paidCallback($accepted->checkoutRequestId, $push->amount)))
                ->delay(now()->addSeconds($this->completeAfterSeconds));
        }

        return $accepted;
    }

    /** Unless a test says otherwise, the person paid. */
    public function queryStatus(MpesaAccount $account, string $checkoutRequestId): StkOutcome
    {
        if ($this->down) {
            throw GatewayUnavailable::because('the fake gateway is down.');
        }

        return $this->queryAnswers[$checkoutRequestId] ?? StkOutcome::paid($checkoutRequestId);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function parseCallback(array $payload): StkOutcome
    {
        return StkCallbackParser::parse($payload);
    }

    public function registerC2bUrls(MpesaAccount $account, string $confirmationUrl, string $validationUrl): void
    {
        if ($this->down) {
            throw GatewayUnavailable::because('the fake gateway is down.');
        }

        if ($this->refusal !== null) {
            throw GatewayRefused::because($this->refusal);
        }

        $this->c2bRegistrations[] = ['account' => $account, 'confirmation' => $confirmationUrl, 'validation' => $validationUrl];
    }

    public function refuse(string $reason): self
    {
        $this->refusal = $reason;

        return $this;
    }

    public function breakDown(bool $down = true): self
    {
        $this->down = $down;

        return $this;
    }

    public function queryWillSay(StkOutcome $outcome): self
    {
        $this->queryAnswers[$outcome->checkoutRequestId] = $outcome;

        return $this;
    }

    public function lastCheckoutRequestId(): ?string
    {
        $last = end($this->pushes);

        return $last === false ? null : $last['accepted']->checkoutRequestId;
    }

    /**
     * A success callback as Safaricom sends it. The phone number is a made-up Safaricom test-range number.
     *
     * @return array<string, mixed>
     */
    public static function paidCallback(string $checkoutRequestId, Money $amount, ?string $receipt = null, ?CarbonImmutable $at = null): array
    {
        return ['Body' => ['stkCallback' => [
            'MerchantRequestID' => 'fake-merchant',
            'CheckoutRequestID' => $checkoutRequestId,
            'ResultCode' => 0,
            'ResultDesc' => 'The service request is processed successfully.',
            'CallbackMetadata' => ['Item' => [
                ['Name' => 'Amount', 'Value' => intdiv($amount->minor, 100)],
                ['Name' => 'MpesaReceiptNumber', 'Value' => $receipt ?? 'FK'.Str::upper(Str::random(8))],
                ['Name' => 'Balance'],
                ['Name' => 'TransactionDate', 'Value' => (int) ($at ?? CarbonImmutable::now('Africa/Nairobi'))->setTimezone('Africa/Nairobi')->format('YmdHis')],
                ['Name' => 'PhoneNumber', 'Value' => 254700000000],
            ]],
        ]]];
    }

    /**
     * A failure callback: 1032 is "cancelled by the user", 1037 "the phone couldn't be reached".
     *
     * @return array<string, mixed>
     */
    public static function failedCallback(string $checkoutRequestId, int $resultCode = 1032, string $resultDesc = 'Request cancelled by user'): array
    {
        return ['Body' => ['stkCallback' => [
            'MerchantRequestID' => 'fake-merchant',
            'CheckoutRequestID' => $checkoutRequestId,
            'ResultCode' => $resultCode,
            'ResultDesc' => $resultDesc,
        ]]];
    }
}
