<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Identity\Jobs\IssueOtp;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Messaging\Sms\SmsSender;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Sends and checks the six-digit sign-in codes for the app (SPEC §11, §12).
 *
 * - A code is valid for 5 minutes and survives 5 wrong tries; then it is burnt.
 * - A phone gets at most 3 codes per 10 minutes, and at most 20 wrong guesses a day at its live codes. Tries when the
 *   phone has no live code don't count, so junk requests can't lock a member out. Sending a new code replaces the old
 *   one.
 * - Only an HMAC-SHA256 of the code (keyed with the app key and bound to the phone) is stored.
 * - Unknown numbers get the same answers and the same limits as known ones, so the API never reveals who is
 *   registered. The request does the same work for both (a rate-limit hit and a queued IssueOtp job); the lookup,
 *   the code and the text happen in the job. People join through their group (an official adds them), not by signing
 *   up here.
 */
final readonly class OtpBroker
{
    public const int LENGTH = 6;

    public const int TTL_SECONDS = 300;

    public const int MAX_ATTEMPTS = 5;

    public const int MAX_SENDS = 3;

    public const int SEND_WINDOW_SECONDS = 600;

    public const int MAX_FAILED_VERIFIES_PER_DAY = 20;

    public function __construct(private SmsSender $sms) {}

    /**
     * Rate-limits the request and queues the code.
     *
     * @throws TooManyOtpRequests
     */
    public function send(PhoneNumber $phone): void
    {
        $key = 'otp-send:'.$phone->e164;

        if (RateLimiter::tooManyAttempts($key, self::MAX_SENDS)) {
            throw new TooManyOtpRequests(RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, self::SEND_WINDOW_SECONDS);

        dispatch(new IssueOtp($phone->e164));
    }

    /**
     * Creates a code and texts it, if someone has this number. Runs in the IssueOtp job.
     */
    public function issue(PhoneNumber $phone): void
    {
        $user = User::query()->where('phone', $phone->e164)->first();

        if ($user === null) {
            return;
        }

        $code = $this->generateCode();

        DB::transaction(function () use ($phone, $code): void {
            OtpCode::query()->where('phone', $phone->e164)->whereNull('consumed_at')->delete();

            OtpCode::query()->create([
                'phone' => $phone->e164,
                'code_hash' => $this->hash($phone, $code),
                'expires_at' => now()->addSeconds(self::TTL_SECONDS),
            ]);
        });

        $message = __('sms.otp', [
            'app' => config()->string('app.name'),
            'code' => $code,
            'minutes' => intdiv(self::TTL_SECONDS, 60),
        ], $user->locale);

        $this->sms->send($phone->e164, is_string($message) ? $message : $code);
    }

    /**
     * Checks a code. Returns the person on success and null otherwise, for every kind of failure alike: wrong code,
     * expired, burnt, already used, or a number nobody has.
     */
    public function verify(PhoneNumber $phone, string $code): ?User
    {
        $failures = 'otp-verify-failures:'.$phone->e164;

        // Bounds guessing from many IPs: 3 codes × 5 tries every 10 minutes would otherwise allow ~2,000 tries a day.
        // Only real guesses against a live code count, so nobody can lock a member out with junk requests alone:
        // every code they would have to guess against is texted to the member first.
        if (RateLimiter::tooManyAttempts($failures, self::MAX_FAILED_VERIFIES_PER_DAY)) {
            return null;
        }

        // true: the code matched; false: a wrong guess at a live code; null: there was no live code to guess at.
        $outcome = DB::transaction(function () use ($phone, $code): ?bool {
            // The lock serialises guesses, so parallel requests can't get more than MAX_ATTEMPTS tries at one code.
            $otp = OtpCode::query()
                ->where('phone', $phone->e164)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($otp === null || $otp->attempts >= self::MAX_ATTEMPTS) {
                return null;
            }

            $otp->attempts++;
            $matches = hash_equals($otp->code_hash, $this->hash($phone, $code));

            if ($matches) {
                $otp->consumed_at = now();
            }

            $otp->save();

            return $matches;
        });

        if ($outcome === false) {
            RateLimiter::hit($failures, 86_400);
        }

        if ($outcome !== true) {
            return null;
        }

        RateLimiter::clear($failures);

        $user = User::query()->where('phone', $phone->e164)->first();

        if ($user !== null && $user->phone_verified_at === null) {
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        return $user;
    }

    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);
    }

    private function hash(PhoneNumber $phone, string $code): string
    {
        return hash_hmac('sha256', $phone->e164.'|'.$code, config()->string('app.key'));
    }
}
