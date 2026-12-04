<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\C2bGroupLocator;
use App\Domain\Payments\Enums\C2bValidation;
use App\Domain\Payments\Gateway\C2bPaymentParser;
use App\Domain\Payments\Gateway\InvalidCallback;
use App\Domain\Payments\Gateway\MpesaValues;
use App\Domain\Payments\MemberAccounts;
use InvalidArgumentException;

/**
 * Answers Safaricom's validation request, sent before a paybill payment goes through (SPEC §10). Safaricom waits about
 * eight seconds, so this only reads; nothing is stored until the confirmation.
 *
 * It rejects only a paybill account number that is no member of the group who can pay (C2B00012), so the payer can
 * retype it. Everything else is accepted: a till has no account number, and refusing money over a doubt here would
 * stop a member paying their own group. Validation is off unless the group asks Safaricom to switch it on, so the
 * confirmation must handle any account number anyway.
 */
final readonly class ValidateC2bPayment
{
    public function __construct(
        private C2bGroupLocator $locator,
        private MemberAccounts $accounts,
        private CurrentGroup $currentGroup,
    ) {}

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function handle(array $payload): C2bValidation
    {
        try {
            $payment = C2bPaymentParser::parse($payload);
        } catch (InvalidCallback) {
            return $this->amountIsValid($payload['TransAmount'] ?? null) ? C2bValidation::Accept : C2bValidation::InvalidAmount;
        }

        $group = $this->locator->groupFor($payment->shortcode);

        if (! $group instanceof Group || $payment->billRef === null) {
            return C2bValidation::Accept;
        }

        $member = $this->currentGroup->run($group, fn (): ?Membership => $this->accounts->find($payment->billRef));
        $canPay = $member instanceof Membership && in_array($member->status, [MembershipStatus::Active, MembershipStatus::Suspended], true);

        return $canPay ? C2bValidation::Accept : C2bValidation::InvalidAccount;
    }

    private function amountIsValid(mixed $value): bool
    {
        try {
            return MpesaValues::amount($value)->isPositive();
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
