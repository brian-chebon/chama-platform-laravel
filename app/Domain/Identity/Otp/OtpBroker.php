<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Identity\PhoneNumber;
use App\Domain\Messaging\Jobs\SendSms;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Sends and checks the six-digit sign-in codes for the app (SPEC §11, §12).
 *
 * - A code is valid for 5 minutes and survives 5 wrong tries; then it is burnt.
 * - A phone gets at most 3 codes per 10 minutes. Sending a new code replaces the old one.
 * - Only an HMAC-SHA256 of the code (keyed with the app key and bound to the phone) is stored.
 * - Unknown numbers get the same answers and the same limits as known ones, so the API never reveals who is
 *   registered. People join through their group (an official adds them), not by signing up here.
 */
final readonly class OtpBroker
{
    public const int LENGTH = 6;

    public const int TTL_SECONDS = 300;

    public const int MAX_ATTEMPTS = 5;

    public const int MAX_SENDS = 3;

    public const int SEND_WINDOW_SECONDS = 600;

    /**
     * @throws TooManyOtpRequests
     */
    public function send(PhoneNumber $phone): void
    {
        $key = 'otp-send:'.$phone->e164;

        if (RateLimiter::tooManyAttempts($key, self::MAX_SENDS)) {
            throw new TooManyOtpRequests(RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, self::SEND_WINDOW_SECONDS);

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

        dispatch(new SendSms($phone->e164, __('sms.otp', [
            'code' => $code,
            'minutes' => intdiv(self::TTL_SECONDS, 60),
        ], $user->locale)));
    }

    /**
     * Checks a code. Returns the person on success and null otherwise, for every kind of failure alike: wrong code,
     * expired, burnt, already used, or a number nobody has.
     */
    public function verify(PhoneNumber $phone, string $code): ?User
    {
        $accepted = DB::transaction(function () use ($phone, $code): bool {
            // The lock serialises guesses, so parallel requests can't get more than MAX_ATTEMPTS tries at one code.
            $otp = OtpCode::query()
                ->where('phone', $phone->e164)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($otp === null || $otp->attempts >= self::MAX_ATTEMPTS) {
                return false;
            }

            $otp->attempts++;
            $matches = hash_equals($otp->code_hash, $this->hash($phone, $code));

            if ($matches) {
                $otp->consumed_at = now();
            }

            $otp->save();

            return $matches;
        });

        if (! $accepted) {
            return null;
        }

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
