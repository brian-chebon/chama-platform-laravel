<?php

declare(strict_types=1);

namespace App\Domain\Payments\Actions;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Exceptions\PaymentRefused;
use App\Domain\Payments\Gateway\GatewayRefused;
use App\Domain\Payments\Gateway\GatewayUnavailable;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\StkPush;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\MpesaAccounts;
use App\Domain\Shared\Money;
use App\Models\User;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Sends an M-Pesa Express prompt to a member's phone for a contribution (SPEC §10).
 *
 * The request row is written before Safaricom is called, so even a crash mid-call leaves a trace. Nothing is posted
 * here: money is only recorded when Safaricom says it arrived. A status query is queued for when the callback is late.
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

    public function handle(Membership $member, ContributionSchedule $schedule, Money $amount, PhoneNumber $phone, ?User $requestedBy = null): MpesaStkRequest
    {
        $this->check($member, $schedule, $amount, $phone);
        $account = $this->accounts->forCurrentGroup();

        // One open prompt per member: a second one would only be refused by Safaricom, and a double tap must not
        // send two. The lock covers the check and the insert; the pending row covers the rest of the window.
        $lock = Cache::lock("mpesa-stk:{$member->getKey()}", 10);

        if (! $lock->get()) {
            throw PaymentRefused::alreadyPrompting();
        }

        try {
            $this->refuseIfPrompting($member);

            $request = MpesaStkRequest::query()->create([
                'member_id' => $member->getKey(),
                'schedule_id' => $schedule->getKey(),
                'amount_minor' => $amount,
                'phone_masked' => $phone->masked(),
                'account_reference' => Str::limit($member->member_no, 12, ''),
                'status' => StkStatus::Pending,
                'requested_by' => $requestedBy?->getKey(),
            ]);
        } finally {
            $lock->release();
        }

        try {
            $accepted = $this->gateway->initiateCollection($account, new StkPush(
                $phone,
                $amount,
                $request->account_reference,
                Str::limit($schedule->name, 13, ''),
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

    private function check(Membership $member, ContributionSchedule $schedule, Money $amount, PhoneNumber $phone): void
    {
        if (! $member->isActive()) {
            throw PaymentRefused::inactiveMember($member->member_no);
        }

        if (! $schedule->active) {
            throw PaymentRefused::inactiveSchedule($schedule->name);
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
