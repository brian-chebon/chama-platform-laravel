<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

/**
 * Collecting money from a member's phone (SPEC §10). DarajaGateway talks to Safaricom; FakeGateway stands in for it
 * in tests and the demo, so neither ever calls the network.
 */
interface PaymentGateway
{
    /**
     * Sends the prompt. Returns once Safaricom has accepted the request, long before the person types their PIN.
     *
     * @throws GatewayRefused when Safaricom rejects the request (a bad number or shortcode, say)
     * @throws GatewayUnavailable when Safaricom can't be reached or fails
     */
    public function initiateCollection(MpesaAccount $account, StkPush $push): StkPushAccepted;

    /**
     * Asks Safaricom how a prompt ended, for when its callback hasn't arrived.
     *
     * @throws GatewayUnavailable
     */
    public function queryStatus(MpesaAccount $account, string $checkoutRequestId): StkOutcome;

    /**
     * Reads a callback body.
     *
     * @param  array<array-key, mixed>  $payload
     *
     * @throws InvalidCallback
     */
    public function parseCallback(array $payload): StkOutcome;

    /**
     * Tells Safaricom where to send C2B validation and confirmation requests for $account's shortcode. In the sandbox it
     * can be repeated; in production it is a one-time call, changed only by deleting the URLs on the Daraja portal.
     * If Safaricom can't reach the validation URL in time, the payment is completed anyway (ResponseType Completed),
     * so a member's money is never refused because this platform is down.
     *
     * @throws GatewayRefused when Safaricom rejects the URLs (already registered in production, say)
     * @throws GatewayUnavailable
     */
    public function registerC2bUrls(MpesaAccount $account, string $confirmationUrl, string $validationUrl): void;
}
