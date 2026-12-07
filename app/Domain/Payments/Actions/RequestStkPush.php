<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanInstallment;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Exceptions\IdempotencyKeyReused;
use App\Domain\Payments\Exceptions\PaymentRefused;
use App\Domain\Payments\Gateway\GatewayRefused;
use App\Domain\Payments\Gateway\GatewayUnavailable;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\StkPush;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\MpesaAccounts;
use App\Domain\Payments\StkTarget;
use App\Domain\Shared\Money;
use App\Models\User;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Sends an M-Pesa Express prompt to a member's phone for a contribution, one of their fines, or a repayment on their
 * loan (SPEC §10).
 *
 * The request row is written before Safaricom is called, so even a crash mid-call leaves a trace. Nothing is posted
 * here: money is only recorded when Safaricom says it arrived. A status query is queued for when the callback is late.
 *
 * With an idempotency key, a repeat (the app retrying after a dropped connection) gets the first request back, however
 * it ended, and Safaricom is not called again. The same key for a different target or amount is refused.
 */
final readonly class RequestStkPush
{
    /** M-Pesa's limit for one customer payment, in shillings. */
    public const int MAX_SHILLINGS = 250_000;

    /** How long a member must wait before a second prompt, unless the first is settled sooner. */
    public const int PROMPT_SECONDS = 120;

    public function __construct(
        private PaymentGateway $gateway,
        private MpesaAccounts $accounts,
        private CurrentGroup $currentGroup,
        private Config $config,
    ) {}

    /**
     * A prompt for a contribution to $schedule.
     *
     * @throws IdempotencyKeyReused
     */
    public function handle(
        Membership $member,
        ContributionSchedule $schedule,
        Money $amount,
        PhoneNumber $phone,
        ?User $requestedBy = null,
        ?string $idempotencyKey = null,
    ): MpesaStkRequest {
        return $this->prompt($member, StkTarget::contribution($schedule), $amount, $phone, $requestedBy, $idempotencyKey);
    }

    /**
     * The returned request was made earlier, by the same key, when `wasRecentlyCreated` is false.
     *
     * @throws IdempotencyKeyReused
     */
    public function prompt(
        Membership $member,
        StkTarget $target,
        Money $amount,
        PhoneNumber $phone,
        ?User $requestedBy = null,
        ?string $idempotencyKey = null,
    ): MpesaStkRequest {
        // Before the checks: a replay answers what happened, even if the member or what they paid has changed since.
        $earlier = $this->earlier($member, $target, $amount, $idempotencyKey);

        if ($earlier instanceof MpesaStkRequest) {
            return $earlier;
        }

        $this->check($member, $target, $amount, $phone);
        $account = $this->accounts->forCurrentGroup();

        // One open prompt per member: a second one would only be refused by Safaricom, and a double tap must not
        // send two. The lock covers the check and the insert; the pending row covers the rest of the window.
        $lock = Cache::lock("mpesa-stk:{$member->getKey()}", 10);

        if (! $lock->get()) {
            throw PaymentRefused::alreadyPrompting();
        }

        try {
            // Again under the lock, for a repeat that arrived while the first was being written.
            $earlier = $this->earlier($member, $target, $amount, $idempotencyKey);

            if ($earlier instanceof MpesaStkRequest) {
                return $earlier;
            }

            $this->refuseIfPrompting($member);

            $request = MpesaStkRequest::query()->create([
                'member_id' => $member->getKey(),
                ...$target->columns(),
                'amount_minor' => $amount,
                'phone_masked' => $phone->masked(),
                'account_reference' => Str::limit($member->member_no, 12, ''),
                'status' => StkStatus::Pending,
                'requested_by' => $requestedBy?->getKey(),
                'idempotency_key' => $idempotencyKey,
            ]);
        } finally {
            $lock->release();
        }

        try {
            $accepted = $this->gateway->initiateCollection($account, new StkPush(
                $phone,
                $amount,
                $request->account_reference,
                $target->description(),
                $this->callbackUrl(),
            ));
        } catch (GatewayRefused|GatewayUnavailable $e) {
            $request->forceFill(['status' => StkStatus::Failed, 'result_desc' => $e->getMessage(), 'settled_at' => now()])->save();

            throw $e;
        }

        $request->forceFill([
            'merchant_request_id' => $accepted->merchantRequestId,
            'checkout_request_id' => $accepted->checkoutRequestId,
        ])->save();

        dispatch(new QueryStkStatus($this->currentGroup->get()->getKey(), $request->getKey()))
            ->delay(now()->addSeconds($this->config->integer('services.mpesa.query_after', 90)));

        return $request;
    }

    /**
     * @throws IdempotencyKeyReused
     */
    private function earlier(Membership $member, StkTarget $target, Money $amount, ?string $key): ?MpesaStkRequest
    {
        if ($key === null) {
            return null;
        }

        $earlier = MpesaStkRequest::query()->where('member_id', $member->getKey())->where('idempotency_key', $key)->first();

        if ($earlier instanceof MpesaStkRequest && (! $target->matches($earlier) || ! $earlier->amount_minor->equals($amount))) {
            throw IdempotencyKeyReused::forDifferentPayment();
        }

        return $earlier;
    }

    private function check(Membership $member, StkTarget $target, Money $amount, PhoneNumber $phone): void
    {
        if (! $member->isActive()) {
            throw PaymentRefused::inactiveMember($member->member_no);
        }

        if ($target->schedule instanceof ContributionSchedule && ! $target->schedule->active) {
            throw PaymentRefused::inactiveSchedule($target->schedule->name);
        }

        if ($target->fine instanceof Fine) {
            $this->checkFine($member, $target->fine, $amount);
        }

        if ($target->loan instanceof Loan) {
            $this->checkLoan($member, $target->loan, $amount);
        }

        if ($amount->minor % 100 !== 0) {
            throw PaymentRefused::wholeShillings();
        }

        if ($amount->minor < 100 || $amount->minor > self::MAX_SHILLINGS * 100) {
            throw PaymentRefused::outOfRange(self::MAX_SHILLINGS);
        }

        if (! str_starts_with($phone->e164, '+254')) {
            throw PaymentRefused::notKenyan();
        }
    }

    /**
     * Members pay their own fines; an official records cash for anyone on the Fines page.
     */
    private function checkFine(Membership $member, Fine $fine, Money $amount): void
    {
        if ($fine->member_id !== $member->getKey()) {
            throw PaymentRefused::notYours();
        }

        if (! $fine->isOutstanding()) {
            throw PaymentRefused::nothingOwed();
        }

        if ($amount->greaterThan($fine->remaining())) {
            throw PaymentRefused::moreThanOwed($fine->remaining()->format());
        }
    }

    /**
     * The borrower repays their own loan, up to what is owed on it now (principal, interest and penalties).
     */
    private function checkLoan(Membership $member, Loan $loan, Money $amount): void
    {
        if ($loan->member_id !== $member->getKey()) {
            throw PaymentRefused::notYours();
        }

        if (! $loan->isStatus(LoanStatus::Active, LoanStatus::Defaulted)) {
            throw PaymentRefused::nothingOwed();
        }

        $owed = $loan->installments()->get()->reduce(fn (Money $sum, LoanInstallment $i): Money => $sum->plus($i->owed()), Money::zero());

        if ($amount->greaterThan($owed)) {
            throw PaymentRefused::moreThanOwed($owed->format());
        }
    }

    private function refuseIfPrompting(Membership $member): void
    {
        $open = MpesaStkRequest::query()
            ->where('member_id', $member->getKey())
            ->where('status', StkStatus::Pending)
            ->where('created_at', '>', now()->subSeconds(self::PROMPT_SECONDS))
            ->exists();

        if ($open) {
            throw PaymentRefused::alreadyPrompting();
        }
    }

    /**
     * Safaricom must reach this over public HTTPS. Locally that is a tunnel (docs/SETUP.md §4), hence a separate base
     * URL. The secret path segment is the callback's only credential, so it is long and random.
     */
    private function callbackUrl(): string
    {
        $base = $this->config->get('services.mpesa.callback_base_url');
        $base = is_string($base) && $base !== '' ? $base : $this->config->string('app.url');

        return rtrim($base, '/').route('webhooks.mpesa.stk', ['secret' => $this->config->string('services.mpesa.callback_secret')], absolute: false);
    }
}
